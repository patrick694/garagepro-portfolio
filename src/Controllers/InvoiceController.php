<?php

declare(strict_types=1);

namespace GaragePro\Controllers;

use GaragePro\Core\Response;
use GaragePro\Exceptions\ResourceNotFoundException;
use GaragePro\Exceptions\ValidationException;
use GaragePro\Core\Database;
use GaragePro\Services\Invoice\InvoiceDataProvider;
use GaragePro\Services\Invoice\InvoiceEmailRenderer;
use GaragePro\Services\Invoice\InvoicePdfService;
use GaragePro\Services\BelgianInvoice;
use GaragePro\Services\CompanySettings;
use GaragePro\Services\CodaService;
use GaragePro\Services\InvoiceService;
use GaragePro\Services\PaymentBookingService;
use GaragePro\Utils\Vin;
use GaragePro\Validators\InvoiceValidator;

class InvoiceController extends ResourceController
{
    protected string $table = 'invoices';
    protected string $entityName = 'Factuur';
    protected string $resourceName = 'invoice';
    protected ?string $validatorClass = InvoiceValidator::class;
    protected array $filterableColumns = ['type', 'payment_status', 'customer_id', 'tracked_status'];
    protected array $searchColumns = ['id', 'invoice_number', 'customer_id', 'workorder_id', 'notes', 'vin'];
    protected array $allowedColumns = [
        'invoice_number', 'type', 'customer_id', 'workorder_id',
        'subtotal', 'vat_amount', 'total', 'payment_status', 'payment_type',
        'issue_date', 'due_date', 'paid_date', 'sent_date',
        'notes', 'tracked_status',
        'service_date', 'vat_regime', 'original_invoice_id', 'vin',
        'buyer_reference', 'purchase_order_reference',
    ];

    private ?InvoiceService $invoiceService = null;

    private function getInvoiceService(): InvoiceService
    {
        return $this->invoiceService ??= new InvoiceService();
    }

    public function index(): Response
    {
        try {
            $this->requirePermission($this->getResourceName(), 'index');
            $pagination = $this->getPaginationParams();

            $filters = [];
            foreach ($this->filterableColumns as $col) {
                $val = $this->getRequest()->getQuery($col);
                if ($val !== null && $val !== '') {
                    $filters[$col] = $val;
                }
            }
            if ($search = $this->getRequest()->getQuery('search')) {
                $filters['search'] = $search;
            }

            $all = $this->getRequest()->getQuery('all') === '1';
            if ($all) {
                $this->requireRole('admin');
            }
            $data = $this->getInvoiceService()->listWithRelations(
                $pagination['page'],
                $pagination['per_page'],
                $filters,
                $all
            );

            return $this->success($data);
        } catch (\GaragePro\Exceptions\AuthenticationException $e) {
            return $this->error($e->getMessage(), 'AUTH_ERROR', [], 401);
        } catch (\GaragePro\Exceptions\AuthorizationException $e) {
            throw $e;
        } catch (\Exception $e) {
            $this->logger->error("{$this->entityName} index error", ['error' => $e->getMessage()]);
            return $this->error('Interne fout', 'INTERNAL_ERROR', [], 500);
        }
    }

    public function show(): Response
    {
        try {
            $this->requirePermission($this->getResourceName(), 'show');
            $id = (int)$this->getRequest()->getParam('id');
            $item = $this->getInvoiceService()->findByIdWithRelations($id);

            if (!$item) {
                return $this->notFound("{$this->entityName} niet gevonden");
            }

            return $this->success($item);
        } catch (\GaragePro\Exceptions\AuthenticationException $e) {
            return $this->error($e->getMessage(), 'AUTH_ERROR', [], 401);
        } catch (\GaragePro\Exceptions\AuthorizationException $e) {
            throw $e;
        } catch (\Exception $e) {
            return $this->error('Interne fout', 'INTERNAL_ERROR', [], 500);
        }
    }

    /**
     * POST /api/v1/invoices/from-workorder/{wo_id}
     *
     * Maakt een concept-factuur aan vanuit een werkorder incl. alle werkregels
     * als factuurregels. Retourneert de nieuwe factuur + lijnen.
     */
    public function createFromWorkOrder(): Response
    {
        try {
            $this->requirePermission('invoice', 'store');
            $workorderId = (int)$this->getRequest()->getParam('wo_id');
            $result = $this->getInvoiceService()->createFromWorkOrder($workorderId);

            return $this->success($result, 201);
        } catch (\GaragePro\Exceptions\AuthenticationException $e) {
            return $this->error($e->getMessage(), 'AUTH_ERROR', [], 401);
        } catch (\GaragePro\Exceptions\AuthorizationException $e) {
            throw $e;
        } catch (ResourceNotFoundException $e) {
            return $this->notFound($e->getMessage());
        } catch (ValidationException $e) {
            return $this->error($e->getMessage(), 'VALIDATION_ERROR', [], 422);
        } catch (\Exception $e) {
            return $this->handleInternalError('createFromWorkOrder error', $e);
        }
    }

    /**
     * Server-totalen voor handmatige factuur. Client-totaal wordt genegeerd:
     * met lijnen tellen de lijnen, zonder lijnen subtotal + vat_amount.
     *
     * @param array<int, array<string, mixed>>|null $lines
     * @return array{subtotal: float, vat_amount: float, total: float}
     */
    public static function computeManualTotals(
        ?array $lines,
        float $subtotal,
        float $vatAmount,
        string $vatRegime = 'standaard'
    ): array {
        if ($lines !== null && $lines !== []) {
            return CompanySettings::totalsFromLines($lines, null, $vatRegime);
        } else {
            $subtotal = round($subtotal, 2);
            $vatAmount = round($vatAmount, 2);
        }
        return [
            'subtotal' => $subtotal,
            'vat_amount' => $vatAmount,
            'total' => round($subtotal + $vatAmount, 2),
        ];
    }

    /** Belgische btw-tarieven (enige geldige lijnpercentages). */
    public static function validVatRate(mixed $value): bool
    {
        return is_numeric($value)
            && in_array((float) $value, [0.0, 6.0, 12.0, 21.0], true);
    }

    /**
     * Past een btw-bedrag bij subtotaal x een geldig tarief?
     * Vrijgestelde regimes (marge/verlegging/vrijgesteld/
     * intracommunautair) hebben 0 btw op de factuur.
     */
    public static function vatAmountConsistent(
        float $subtotal,
        float $vatAmount,
        string $regime = 'standaard'
    ): bool {
        if ($regime !== 'standaard') {
            return abs($vatAmount) < 0.005;
        }
        // Handmatige kopfactuur: btw-bedrag is een vrij €-bedrag uit
        // de UI (gemengde tarieven mogelijk), dus geen tarief-match
        // afdwingen. Wel sanity: niet negatief en nooit meer dan het
        // subtotaal zelf. Lijn-btw blijft strikt 0/6/12/21.
        return $vatAmount >= -0.005 && $vatAmount <= $subtotal + 0.02;
    }

    /**
     * Credit-cap hercontrole voor een bestaande creditnota
     * (na lijnwijziging / bij uitgifte): totaal van alle
     * creditnota's op het origineel mag het origineel niet
     * overschrijden. Caller houdt transactie/lock vast.
     */
    public static function creditCapStillOk(int $creditInvoiceId): bool
    {
        $credit = Database::fetchOne(
            'SELECT total, original_invoice_id, type FROM invoices WHERE id = ?',
            [$creditInvoiceId]
        );
        if (
            !$credit || ($credit['type'] ?? '') !== 'creditnota'
            || empty($credit['original_invoice_id'])
        ) {
            return true;
        }
        // Rij-lock op het origineel serialiseert cap-controles op
        // MySQL; SQLite (tests) kent geen FOR UPDATE.
        $lock = Database::getInstance()->getAttribute(\PDO::ATTR_DRIVER_NAME) === 'mysql'
            ? ' FOR UPDATE' : '';
        $original = Database::fetchOne(
            'SELECT total FROM invoices WHERE id = ?' . $lock,
            [(int) $credit['original_invoice_id']]
        );
        if (!$original) {
            return false;
        }
        $credited = Database::fetchOne(
            "SELECT COALESCE(SUM(total), 0) AS credited FROM invoices
             WHERE original_invoice_id = ? AND type = 'creditnota'
               AND COALESCE(payment_status, 'concept') <> 'geannuleerd'
               AND deleted_at IS NULL",
            [(int) $credit['original_invoice_id']]
        );
        return !self::creditCapExceeded(
            (float) $original['total'],
            (float) ($credited['credited'] ?? 0),
            0.0
        );
    }

    public function store(): Response
    {
        $this->requirePermission('invoice', 'store');
        $data = $this->getRequest()->getJson();
        if ($unknownError = $this->rejectUnknownFields($data, ['lines', 'total_amount'])) {
            return $unknownError;
        }

        $lines = null;
        if (isset($data['lines'])) {
            if (!is_array($data['lines'])) {
                return $this->error('lines moet een array zijn', 'VALIDATION_ERROR', [], 422);
            }
            $lines = $data['lines'];
            foreach ($lines as $line) {
                if (
                    !is_array($line)
                    || !isset($line['quantity'], $line['unit_price'])
                    || !is_numeric($line['quantity']) || !is_numeric($line['unit_price'])
                    || (float) $line['quantity'] <= 0 || (float) $line['unit_price'] < 0
                    || (isset($line['vat_percentage'])
                        && !self::validVatRate($line['vat_percentage']))
                ) {
                    return $this->error('Ongeldige factuurlijn', 'VALIDATION_ERROR', [], 422);
                }
            }
        }
        unset($data['lines'], $data['total'], $data['total_amount'], $data['invoice_number']);

        // Type/original zijn server-side: een creditnota ontstaat
        // alleen via POST /{id}/credit-note (met cap-controle).
        // Client-type creditnota + eigen original_invoice_id omzeilde
        // de cap volledig.
        if (($data['type'] ?? 'factuur') === 'creditnota') {
            return $this->error(
                'Een creditnota maak je via de creditnota-actie op de originele factuur',
                'VALIDATION_ERROR',
                [],
                422
            );
        }
        if (!empty($data['original_invoice_id'])) {
            return $this->error(
                'original_invoice_id is server-side en kan niet gezet worden',
                'VALIDATION_ERROR',
                [],
                422
            );
        }
        $data['original_invoice_id'] = null;

        // Klant moet bestaan (FK-fout was een misleidende 500/422).
        if (!empty($data['customer_id'])) {
            $customer = Database::fetchOne(
                'SELECT id FROM customers WHERE id = ?',
                [(int) $data['customer_id']]
            );
            if (!$customer) {
                return $this->error('Klant niet gevonden', 'VALIDATION_ERROR', [], 422);
            }
        }

        // Handmatige factuur start altijd als concept; betaald/verstuurd
        // kan alleen via de statusovergangen in update().
        $data['payment_status'] = 'concept';
        $data['paid_date'] = null;
        $data['sent_date'] = null;
        $data['type'] = $data['type'] ?? 'factuur';
        $data['issue_date'] = $data['issue_date'] ?? date('Y-m-d');
        $data['due_date'] = $data['due_date']
            ?? date('Y-m-d', (int) strtotime($data['issue_date'] . ' +' . CompanySettings::paymentDays() . ' days'));

        // GP-067: regime x lijnen afdwingen bij aanmaak. Zonder dit
        // kon verlegging/marge/vrijgesteld/intracommunautair met
        // 21%-lijnen bestaan en als AE/E/K met 21% in de UBL belanden.
        $regime = (string) ($data['vat_regime'] ?? 'standaard');
        if ($lines !== null && $lines !== []) {
            $regimeErrors = BelgianInvoice::regimeLineErrors($lines, $regime);
            if ($regimeErrors !== []) {
                return $this->error(
                    implode('; ', $regimeErrors),
                    'VALIDATION_ERROR',
                    ['vat_regime' => $regimeErrors],
                    422
                );
            }
        }
        $totals = self::computeManualTotals(
            $lines,
            (float) ($data['subtotal'] ?? 0),
            (float) ($data['vat_amount'] ?? 0),
            $regime
        );
        $data['subtotal'] = $totals['subtotal'];
        $data['vat_amount'] = $totals['vat_amount'];
        $data['total'] = $totals['total'];
        // Zonder lijnen moet het btw-bedrag bij een Belgisch tarief
        // (0/6/12/21) op het subtotaal passen; een verzonnen
        // btw-bedrag (bv. 37%) is geen geldige factuur.
        if (
            ($lines === null || $lines === [])
            && !self::vatAmountConsistent(
                $totals['subtotal'],
                $totals['vat_amount'],
                (string) ($data['vat_regime'] ?? 'standaard')
            )
        ) {
            return $this->error(
                'Btw-bedrag ongeldig voor dit subtotaal/regime',
                'VALIDATION_ERROR',
                [],
                422
            );
        }

        if (array_key_exists('vin', $data)) {
            $data['vin'] = Vin::normalize($data['vin']);
        }
        // Chassisnummer automatisch overnemen van het werkorder-
        // voertuig, zodat legal/PDF/UBL het vermelden en een
        // margeregeling-verkoop meteen identificeerbaar is.
        if (empty($data['vin']) && !empty($data['workorder_id'])) {
            $vehicleVin = Database::fetchOne(
                'SELECT v.vin FROM workorders w
                 JOIN vehicles v ON v.id = w.vehicle_id WHERE w.id = ?',
                [(int) $data['workorder_id']]
            );
            if (!empty($vehicleVin['vin'])) {
                $data['vin'] = Vin::normalize($vehicleVin['vin']);
            }
        }
        if ($validationError = $this->validatePayload($data, true)) {
            return $validationError;
        }

        // Werkorder-koppeling: klant moet altijd matchen. Uniciteit +
        // alleen-afgerond gelden alleen voor een factuur; een offerte
        // op een werkorder (GP-038) mag de echte factuur niet
        // blokkeren en zet de werkorder dus ook niet op INVOICED.
        if (!empty($data['workorder_id'])) {
            $wo = Database::fetchOne(
                'SELECT id, status, customer_id FROM workorders WHERE id = ?',
                [(int) $data['workorder_id']]
            );
            if (!$wo) {
                return $this->error('Werkorder niet gevonden', 'VALIDATION_ERROR', [], 422);
            }
            if ((int) $wo['customer_id'] !== (int) $data['customer_id']) {
                return $this->error(
                    'Werkorder hoort bij een andere klant',
                    'VALIDATION_ERROR',
                    [],
                    422
                );
            }
            if (
                $data['type'] === 'factuur'
                && !in_array($wo['status'] ?? '', ['COMPLETED', 'DELIVERED'], true)
            ) {
                return $this->error(
                    'Alleen een afgerond werkorder (COMPLETED) kan gefactureerd worden; '
                    . 'huidige status: ' . (string) ($wo['status'] ?? 'onbekend'),
                    'VALIDATION_ERROR',
                    [],
                    422
                );
            }
            $existing = Database::fetchOne(
                "SELECT COUNT(*) AS c FROM invoices WHERE workorder_id = ?
                 AND COALESCE(type, 'factuur') = 'factuur'
                 AND COALESCE(payment_status, 'concept') <> 'geannuleerd'
                 AND deleted_at IS NULL",
                [(int) $data['workorder_id']]
            );
            if ($data['type'] === 'factuur' && (int) ($existing['c'] ?? 0) > 0) {
                return $this->error('Dit werkorder is al gefactureerd', 'VALIDATION_ERROR', [], 422);
            }
        }

        try {
            Database::beginTransaction();
            try {
                // GP-006: concept-aanduiding, geen definitief nummer
                // of OGM bij aanmaak; die volgen pas bij uitgifte
                // (InvoiceService::issueInvoice/prepareIssue), zodat
                // een verwijderd concept geen gat laat.
                $data['invoice_number'] = 'TMP-' . bin2hex(random_bytes(8));
                $id = (int) $this->getRepo()->create($data);
                Database::execute(
                    'UPDATE invoices SET invoice_number = ?, structured_reference = NULL WHERE id = ?',
                    [CompanySettings::conceptNumber($id), $id]
                );
                foreach ($lines ?? [] as $line) {
                    Database::execute(
                        'INSERT INTO invoice_lines (invoice_id, description, quantity, unit_price, vat_percentage)
                         VALUES (?, ?, ?, ?, ?)',
                        [
                            $id,
                            (string) ($line['description'] ?? ''),
                            (float) $line['quantity'],
                            (float) $line['unit_price'],
                            (float) ($line['vat_percentage'] ?? CompanySettings::vatRate()),
                        ]
                    );
                }
                // Handmatige factuur op een werkorder: WO meteen INVOICED
                // (zelfde transactie), anders blijft hij factureerbaar.
                // Een offerte markeert nooit (GP-038).
                if (!empty($data['workorder_id']) && $data['type'] === 'factuur') {
                    InvoiceService::markWorkorderInvoiced((int) $data['workorder_id']);
                }
                Database::commit();
            } catch (\Throwable $e) {
                Database::rollback();
                throw $e;
            }
            $item = $this->getInvoiceService()->findByIdWithRelations($id);
            return $this->success($item ?? ['id' => $id], 201);
        } catch (\GaragePro\Exceptions\DatabaseException | \PDOException $e) {
            $sqlState = $e instanceof \GaragePro\Exceptions\DatabaseException
                ? $e->sqlState()
                : (string) $e->getCode();
            if (in_array($sqlState, ['23000', '45000'], true)) {
                return $this->error('Dit werkorder is al gefactureerd', 'VALIDATION_ERROR', [], 422);
            }
            return $this->handleInternalError('Factuur store error', $e);
        } catch (\Exception $e) {
            return $this->handleInternalError('Factuur store error', $e);
        }
    }

    private const TRANSITIONS = [
        'concept' => ['concept', 'open', 'verstuurd', 'betaald', 'geannuleerd'],
        'open' => ['open', 'verstuurd', 'deels_betaald', 'betaald', 'vervallen', 'geannuleerd'],
        'verstuurd' => ['verstuurd', 'deels_betaald', 'betaald', 'vervallen', 'geannuleerd'],
        'deels_betaald' => ['deels_betaald', 'betaald', 'vervallen'],
        'vervallen' => ['vervallen', 'deels_betaald', 'betaald'],
        'betaald' => ['betaald'],
        'geannuleerd' => ['geannuleerd'],
    ];

    public function update(): Response
    {
        $this->requirePermission('invoice', 'update');
        $id = (int)$this->getRequest()->getParam('id');
        $data = $this->getRequest()->getJson();
        if ($unknownError = $this->rejectUnknownFields($data, ['total_amount'])) {
            return $unknownError;
        }
        $existing = $this->getRepo()->findById($id);
        if (!$existing) {
            return $this->notFound('Factuur niet gevonden');
        }
        $from = (string)($existing['payment_status'] ?? 'concept');
        $to = isset($data['payment_status']) ? (string)$data['payment_status'] : $from;
        if (isset($data['payment_status'])) {
            if (!in_array($to, self::TRANSITIONS[$from] ?? [], true)) {
                return $this->error("Statusovergang {$from} -> {$to} is niet toegestaan", 'VALIDATION_ERROR', [], 422);
            }
            if ($to === 'betaald' && empty($data['paid_date']) && empty($existing['paid_date'])) {
                $data['paid_date'] = date('Y-m-d');
            }
            if ($to === 'verstuurd' && $from !== 'verstuurd' && empty($existing['sent_date'])) {
                $data['sent_date'] = date('Y-m-d');
            }
        }
        // Terminale factuur (betaald/geannuleerd): alleen notes mag nog.
        // Datums/klant/type/betaalmethode wijzigen zou de boekhouding
        // achteraf herschrijven.
        if (in_array($from, ['betaald', 'geannuleerd'], true)) {
            $blocked = array_diff(array_keys($data), ['payment_status', 'notes']);
            if ($blocked !== []) {
                return $this->error(
                    'Een ' . $from . ' factuur kan niet meer gewijzigd worden (alleen notities)',
                    'VALIDATION_ERROR',
                    [],
                    422
                );
            }
        } elseif ($from !== 'concept') {
            // Uitgegeven factuur is onwijzigbaar (10-jaar archief):
            // alleen betaalstatus/notities/betaalmethode mogen nog.
            // Correctie loopt via een creditnota, nooit via herschrijven.
            // Ongewijzigde velden meesturen (frontend stuurt vaak het
            // hele object) is geen wijziging; alleen echte verschillen
            // met de uitgegeven factuur worden geweigerd.
            $blocked = [];
            foreach ($data as $field => $value) {
                if (
                    in_array(
                        $field,
                        ['payment_status', 'notes', 'payment_type', 'paid_date', 'sent_date'],
                        true
                    )
                ) {
                    continue;
                }
                if ((string) ($value ?? '') !== (string) ($existing[$field] ?? '')) {
                    $blocked[] = $field;
                }
            }
            if ($blocked !== []) {
                return $this->error(
                    'Een uitgegeven factuur is onwijzigbaar (velden: '
                    . implode(', ', $blocked) . '); gebruik een creditnota voor correcties',
                    'INVOICE_IMMUTABLE',
                    [],
                    422
                );
            }
            if ($to !== 'verstuurd' || $from === 'verstuurd') {
                unset($data['sent_date']);
            }
            if ($to !== 'betaald') {
                unset($data['paid_date']);
            }
        } else {
            if ($to !== 'verstuurd') {
                unset($data['sent_date']);
            }
            if ($to !== 'betaald') {
                unset($data['paid_date']);
            }
        }
        // Totalen zijn server-side: negeer clientwaarden, herbereken uit lijnen als die er zijn.
        // Werkorder-koppeling ligt vast (uniciteit via store/createFromWorkOrder).
        unset($data['subtotal'], $data['vat_amount'], $data['total'], $data['total_amount'], $data['invoice_number'], $data['workorder_id']);
        // Type/original nooit client-zetbaar: concept-factuur naar
        // creditnota omzetten omzeilde de credit-cap.
        if (
            isset($data['type'])
            && (string) $data['type'] !== (string) ($existing['type'] ?? 'factuur')
            && (string) $data['type'] === 'creditnota'
        ) {
            return $this->error(
                'Een creditnota maak je via de creditnota-actie op de originele factuur',
                'VALIDATION_ERROR',
                [],
                422
            );
        }
        if (
            array_key_exists('original_invoice_id', $data)
            && (int) ($data['original_invoice_id'] ?? 0)
                !== (int) ($existing['original_invoice_id'] ?? 0)
        ) {
            return $this->error(
                'original_invoice_id is server-side en kan niet gewijzigd worden',
                'VALIDATION_ERROR',
                [],
                422
            );
        }
        unset($data['original_invoice_id']);
        // GP-038: type en klant liggen vast zodra er een
        // werkorder-koppeling is. Factuur<->offerte wisselen liet de
        // werkorder INVOICED zonder factuur (of factureerbaar mét
        // factuur) achter; klant wisselen gaf een mismatch met de
        // werkorder-klant.
        if (!empty($existing['workorder_id'])) {
            $typeWissel = isset($data['type'])
                && (string) $data['type'] !== (string) ($existing['type'] ?? 'factuur');
            $klantWissel = isset($data['customer_id'])
                && (int) $data['customer_id'] !== (int) ($existing['customer_id'] ?? 0);
            if ($typeWissel || $klantWissel) {
                return $this->error(
                    'Type en klant kunnen niet gewijzigd worden bij een werkorder-koppeling',
                    'VALIDATION_ERROR',
                    [],
                    422
                );
            }
        }
        if (($existing['payment_status'] ?? '') !== 'concept') {
            unset($data['customer_id'], $data['type']);
        }
        if (array_key_exists('vin', $data)) {
            $data['vin'] = Vin::normalize($data['vin']);
        }
        // Verkoop onder margeregeling mag niet uitgegeven worden
        // zonder chassisnummer (concepten van vóór v42 incluis).
        $mergedRegime = (string) ($data['vat_regime'] ?? $existing['vat_regime'] ?? 'standaard');
        $mergedVin = array_key_exists('vin', $data)
            ? $data['vin'] : Vin::normalize($existing['vin'] ?? null);
        if (
            $mergedRegime === 'margeregeling' && $mergedVin === null
            && $from === 'concept' && $to !== 'concept'
        ) {
            return $this->error(
                'Validatie mislukt',
                'VALIDATION_ERROR',
                ['vin' => [
                    'Chassisnummer (VIN) is verplicht bij margeregeling'
                    . ' (verkoop gebruikt voertuig)',
                ]],
                422
            );
        }
        if ($validationError = $this->validatePayload($data, false)) {
            return $validationError;
        }
        // GP-067: regime-wijziging op een concept moet passen bij de
        // bestaande lijnen (standaard 21% -> verlegging zonder de
        // lijnen op 0% te zetten is precies de AE-21%-fout).
        if ($from === 'concept' && isset($data['vat_regime'])) {
            $existingLines = Database::fetchAll(
                'SELECT vat_percentage FROM invoice_lines WHERE invoice_id = ? ORDER BY id',
                [$id]
            );
            $regimeErrors = BelgianInvoice::regimeLineErrors($existingLines, $mergedRegime);
            if ($regimeErrors !== []) {
                return $this->error(
                    implode('; ', $regimeErrors),
                    'VALIDATION_ERROR',
                    ['vat_regime' => $regimeErrors],
                    422
                );
            }
        }
        try {
            Database::beginTransaction();
            try {
                // Rij-lock + herlees status: twee gelijktijdige
                // 'betaald'-updates serialiseren, de tweede boekt
                // geen tweede kasboekregel.
                $locked = Database::fetchOne(
                    'SELECT payment_status FROM invoices WHERE id = ? FOR UPDATE',
                    [$id]
                );
                $lockedFrom = (string) ($locked['payment_status'] ?? $from);
                if ($lockedFrom !== $from) {
                    Database::rollback();
                    if ($to === 'betaald' && $lockedFrom === 'betaald') {
                        return $this->success(['id' => $id, 'message' => 'Factuur was al betaald']);
                    }
                    return $this->error(
                        'Factuur is intussen gewijzigd; vernieuw en probeer opnieuw',
                        'CONFLICT',
                        [],
                        409
                    );
                }
                if (!empty($data)) {
                    $this->getRepo()->updateRecord($id, $data);
                }
                $this->recalculateTotals($id);
                if ($from === 'concept' && in_array($to, ['open', 'verstuurd', 'betaald'], true)) {
                    // GP-039: uitgifte via de gedeelde service
                    // (credit-cap, issued_at, archive_hash,
                    // structured_reference) — zelfde pad als
                    // mail/CODA/betaalpaden.
                    try {
                        InvoiceService::issueInvoice($id, $to, true);
                    } catch (ValidationException $e) {
                        Database::rollback();
                        return $this->error(
                            $e->getMessage(),
                            'CREDIT_LIMIT_EXCEEDED',
                            [],
                            422
                        );
                    }
                }
                // GP-040: handmatig op betaald zetten boekt het
                // restbedrag in het kasboek via de gedeelde
                // boekingsservice (zelfde pad als Sepay/CODA).
                if ($to === 'betaald' && $from !== 'betaald') {
                    $fresh = $this->getRepo()->findById($id) ?? $existing;
                    PaymentBookingService::bookPaidRemaining(
                        $id,
                        (string) ($data['payment_type'] ?? $fresh['payment_type'] ?? 'bank'),
                        $data['paid_date'] ?? $fresh['paid_date'] ?? date('Y-m-d')
                    );
                }
                // Annuleren van de enige factuur: werkorder terug naar
                // COMPLETED, anders blijft het permanent onfactureerbaar.
                if (($data['payment_status'] ?? null) === 'geannuleerd' && !empty($existing['workorder_id'])) {
                    InvoiceService::releaseWorkorderIfNoActiveInvoice((int) $existing['workorder_id']);
                }
                Database::commit();
            } catch (\Throwable $e) {
                Database::rollback();
                throw $e;
            }
            return $this->success(['id' => $id, 'message' => 'Factuur bijgewerkt']);
        } catch (\Exception $e) {
            return $this->handleInternalError('Factuur update error', $e);
        }
    }


    /**
     * POST /api/v1/invoices/{id}/reverse-payment {reason}
     *
     * GP-080: betaling terugdraaien met kasboek-correctie +
     * auditspoor (PaymentBookingService::reversePayment).
     * Idempotent; CODA-afgestemde betalingen geven 422.
     */
    public function reversePayment(): Response
    {
        try {
            $user = $this->requirePermission('invoice', 'update');
            $id = (int) $this->getRequest()->getParam('id');
            $data = $this->getRequest()->getJson();
            if ($unknownError = $this->unknownFieldsError($data, ['reason'])) {
                return $unknownError;
            }
            if (!is_string($data['reason'] ?? null) || trim($data['reason']) === '') {
                return $this->error(
                    'Een reden is verplicht om een betaling terug te draaien',
                    'VALIDATION_ERROR',
                    ['reason' => ['Reden is verplicht']],
                    422
                );
            }
            $result = PaymentBookingService::reversePayment(
                $id,
                $data['reason'],
                isset($user['user_id']) ? (int) $user['user_id'] : null
            );
            return $this->success($result + [
                'message' => $result['already_reversed']
                    ? 'Betaling was al teruggedraaid'
                    : 'Betaling teruggedraaid',
            ]);
        } catch (\GaragePro\Exceptions\AuthorizationException $e) {
            throw $e;
        } catch (ResourceNotFoundException $e) {
            return $this->notFound($e->getMessage());
        } catch (ValidationException $e) {
            return $this->error($e->getMessage(), 'VALIDATION_ERROR', [], 422);
        } catch (\Exception $e) {
            return $this->handleInternalError('reversePayment error', $e);
        }
    }

    public function destroy(): Response
    {
        $this->requirePermission('invoice', 'destroy');
        $id = (int)$this->getRequest()->getParam('id');
        $existing = $this->getRepo()->findById($id);
        if (!$existing) {
            return $this->notFound('Factuur niet gevonden');
        }
        if (($existing['payment_status'] ?? '') !== 'concept') {
            return $this->error('Alleen een conceptfactuur kan verwijderd worden; gebruik een creditnota', 'VALIDATION_ERROR', [], 422);
        }
        try {
            Database::beginTransaction();
            try {
                // GP-038 destroy-race: rij-lock + status-hercontrole
                // binnen de transactie. Zonder lock kon een parallelle
                // update de factuur op betaald zetten ná de check
                // hierboven en deleteRecord() hem alsnog hard wissen.
                $locked = Database::fetchOne(
                    'SELECT payment_status, workorder_id, deleted_at, invoice_number
                     FROM invoices WHERE id = ? FOR UPDATE',
                    [$id]
                );
                if (
                    !$locked
                    || ($locked['payment_status'] ?? '') !== 'concept'
                    || !empty($locked['deleted_at'])
                ) {
                    Database::rollback();
                    return $this->error(
                        'Alleen een conceptfactuur kan verwijderd worden; gebruik een creditnota',
                        'VALIDATION_ERROR',
                        [],
                        422
                    );
                }
                // GP-006: een concept mét definitief nummer (via
                // prepareIssue/mail of van vóór de fix) verwijderen
                // laat een gat in de nummering; annuleer het in
                // plaats daarvan, dan blijft het nummer verklaard.
                $lockedNumber = (string) ($locked['invoice_number'] ?? '');
                if (
                    $lockedNumber !== ''
                    && !CompanySettings::isConceptNumber($lockedNumber)
                    && !str_starts_with($lockedNumber, 'TMP-')
                ) {
                    Database::rollback();
                    return $this->error(
                        'Deze conceptfactuur heeft al een definitief nummer ('
                        . $lockedNumber . '); annuleer ze in plaats van ze te '
                        . 'verwijderen, anders ontstaat een gat in de nummering',
                        'VALIDATION_ERROR',
                        [],
                        422
                    );
                }
                $this->getRepo()->deleteRecord($id);
                // Verwijderen van de enige factuur: werkorder terug naar
                // COMPLETED (zelfde transactie als de delete).
                if (!empty($locked['workorder_id'])) {
                    InvoiceService::releaseWorkorderIfNoActiveInvoice((int) $locked['workorder_id']);
                }
                Database::commit();
            } catch (\Throwable $e) {
                Database::rollback();
                throw $e;
            }
        } catch (\Exception $e) {
            return $this->handleInternalError('Factuur destroy error', $e);
        }
        return $this->success(['message' => 'Factuur verwijderd']);
    }

    /**
     * Herbereken totalen uit de lijnen (per-lijn afronding, zoals overal).
     * $zeroWhenEmpty: na het verwijderen van de laatste lijn moeten de
     * totalen naar 0; bij een gewone factuur-update niet, want een
     * handmatige factuur zonder lijnen heeft legitieme totalen.
     */
    public static function recalculateTotals(int $invoiceId, bool $zeroWhenEmpty = false): void
    {
        $lines = Database::fetchAll(
            'SELECT quantity, unit_price, vat_percentage FROM invoice_lines WHERE invoice_id = ?',
            [$invoiceId]
        );
        if ($lines === [] && !$zeroWhenEmpty) {
            return;
        }
        $invoice = Database::fetchOne(
            'SELECT vat_regime FROM invoices WHERE id = ?',
            [$invoiceId]
        );
        $totals = CompanySettings::totalsFromLines(
            $lines,
            null,
            (string) ($invoice['vat_regime'] ?? 'standaard')
        );
        Database::execute(
            'UPDATE invoices SET subtotal = ?, vat_amount = ?, total = ? WHERE id = ?',
            [$totals['subtotal'], $totals['vat_amount'], $totals['total'], $invoiceId]
        );
    }

    public function pdf(): Response
    {
        $this->requirePermission('invoice', 'show');
        $id = (int)$this->getRequest()->getParam('id');
        $provider = new InvoiceDataProvider();
        $invoice = $provider->loadInvoiceData($id);
        if (!$invoice) {
            return $this->notFound('Factuur niet gevonden');
        }
        $renderer = new InvoiceEmailRenderer();
        $pdf = (new InvoicePdfService($renderer))->generatePdf(
            $invoice,
            $provider->getBedrijf(),
            $renderer->getTypeLabel($invoice['type'] ?? 'factuur')
        );
        $response = new Response($pdf);
        $response->setHeader('Content-Type', 'application/pdf');
        $response->setHeader('Content-Disposition', 'attachment; filename="factuur-' . $id . '.pdf"');
        return $response;
    }

    // ── E-mail versturen ──────────────────────────────────────────────────────

    /**
     * POST /api/v1/invoices/{id}/send
     *
     * Verstuurt de factuur als HTML-email naar het klant-emailadres.
     * Gebruikt PHP mail() — configureer sendmail/postfix op de server voor SMTP.
     */
    public function sendEmail(): Response
    {
        try {
            $this->requirePermission('invoice', 'update');
            $invoiceId = (int) $this->getRequest()->getParam('id');
            $result = $this->getInvoiceService()->sendEmail($invoiceId);

            return $this->success($result);
        } catch (\GaragePro\Exceptions\AuthorizationException $e) {
            throw $e;
        } catch (ValidationException $e) {
            return $this->error($e->getMessage(), 'VALIDATION_ERROR', [], 422);
        } catch (ResourceNotFoundException $e) {
            return $this->notFound($e->getMessage());
        } catch (\RuntimeException $e) {
            $this->logger->error('Mail verzenden mislukt', ['error' => $e->getMessage()]);
            return $this->error('E-mail verzenden mislukt', 'MAIL_ERROR', [], 500);
        } catch (\Exception $e) {
            return $this->handleInternalError('sendEmail error', $e);
        }
    }

    // ── Belgische wettelijke vermeldingen / archief / creditnota ──────

    /**
     * GET /api/v1/invoices/{id}/legal
     * Alle Belgische verplichte vermeldingen + OGM + EPC-payload +
     * btw-uitsplitsing per tarief + nummeringscontrole + archiefinfo.
     */
    public function legal(): Response
    {
        $this->requirePermission('invoice', 'show');
        $id = (int) $this->getRequest()->getParam('id');
        $provider = new InvoiceDataProvider();
        $invoice = $provider->loadInvoiceData($id);
        if (!$invoice) {
            return $this->notFound('Factuur niet gevonden');
        }
        return $this->success(self::legalData($invoice, $provider->getBedrijf()));
    }

    /**
     * Pure opbouw van de wettelijke factuurdata (testbaar zonder DB).
     *
     * @param array<string, mixed> $invoice incl. customer + lines
     * @param array<string, mixed> $bedrijf InvoiceDataProvider::getBedrijf()
     * @return array<string, mixed>
     */
    public static function legalData(array $invoice, array $bedrijf): array
    {
        $customer = $invoice['customer'] ?? [];
        $lines = $invoice['lines'] ?? [];
        $regime = (string) ($invoice['vat_regime'] ?? 'standaard');
        $reference = (string) ($invoice['structured_reference'] ?? '');
        // GP-006: geen verzonnen OGM voor een concept; de fallback
        // op id geldt alleen voor legacy uitgegeven facturen.
        if (
            $reference === '' && !empty($invoice['id'])
            && ($invoice['payment_status'] ?? 'concept') !== 'concept'
        ) {
            $reference = BelgianInvoice::structuredReference((int) $invoice['id']);
        }
        $issueDate = (string) ($invoice['issue_date'] ?? '');
        $dueDate = (string) ($invoice['due_date'] ?? '');
        $paymentDays = ($issueDate !== '' && $dueDate !== '')
            ? max(0, (int) (new \DateTimeImmutable($issueDate))->diff(new \DateTimeImmutable($dueDate))->days)
            : null;
        $total = (float) ($invoice['total'] ?? 0);
        $epc = BelgianInvoice::epcPayload(
            (string) ($bedrijf['naam'] ?? ''),
            (string) ($bedrijf['iban'] ?? ''),
            $total,
            $reference,
            (string) ($bedrijf['bic'] ?? '')
        );
        $customerName = ($customer['company_name'] ?? '')
            ?: trim(($customer['first_name'] ?? '') . ' ' . ($customer['name'] ?? ''));
        // Voertuigvermelding: chassisnummer van de factuur zelf,
        // anders van het gekoppelde werkorder-voertuig.
        $vehicle = is_array($invoice['vehicle'] ?? null) ? $invoice['vehicle'] : [];
        $vin = Vin::normalize($invoice['vin'] ?? $vehicle['vin'] ?? null);
        $vehicleData = Vin::decorate([
            'id' => isset($vehicle['id']) ? (int) $vehicle['id'] : null,
            'license_plate' => $vehicle['license_plate'] ?? null,
            'vin' => $vin,
            'make' => $vehicle['make'] ?? null,
            'model' => $vehicle['model'] ?? null,
        ]);
        return [
            'invoice_id' => (int) ($invoice['id'] ?? 0),
            'invoice_number' => $invoice['invoice_number'] ?? null,
            'type' => $invoice['type'] ?? 'factuur',
            'payment_status' => $invoice['payment_status'] ?? null,
            'immutable' => ($invoice['payment_status'] ?? 'concept') !== 'concept',
            'issue_date' => $issueDate ?: null,
            'service_date' => $invoice['service_date'] ?? null,
            'due_date' => $dueDate ?: null,
            'payment_days' => $paymentDays,
            'supplier' => [
                'name' => $bedrijf['naam'] ?? '',
                'legal_form' => $bedrijf['rechtsvorm'] ?? '',
                'address' => $bedrijf['adres'] ?? '',
                'postal_code' => $bedrijf['postcode'] ?? '',
                'city' => $bedrijf['stad'] ?? '',
                'vat_number' => $bedrijf['btw'] ?? '',
                'enterprise_number' => BelgianInvoice::enterpriseNumber(
                    (string) ($bedrijf['kbo'] ?? $bedrijf['btw'] ?? '')
                ),
                'iban' => $bedrijf['iban'] ?? '',
                'bic' => $bedrijf['bic'] ?? '',
            ],
            'customer' => [
                'name' => $customerName,
                'address' => $customer['address'] ?? '',
                'postal_code' => $customer['postal_code'] ?? '',
                'city' => $customer['city'] ?? '',
                'country' => $customer['country'] ?? 'België',
                'vat_number' => $customer['vat_number'] ?? null,
            ],
            'lines' => array_map(static fn(array $line): array => [
                'description' => $line['description'] ?? '',
                'quantity' => (float) ($line['quantity'] ?? 1),
                'unit_price_excl_vat' => (float) ($line['unit_price'] ?? 0),
                'vat_percentage' => (float) ($line['vat_percentage'] ?? 21),
                'line_excl_vat' => round(
                    (float) ($line['quantity'] ?? 1) * (float) ($line['unit_price'] ?? 0),
                    2
                ),
            ], $lines),
            'tax_breakdown' => BelgianInvoice::taxBreakdown($lines, $regime),
            'subtotal_excl_vat' => (float) ($invoice['subtotal'] ?? 0),
            'vat_amount' => (float) ($invoice['vat_amount'] ?? 0),
            'total_incl_vat' => $total,
            'vat_regime' => $regime,
            'buyer_reference' => $invoice['buyer_reference'] ?? null,
            'purchase_order_reference' => $invoice['purchase_order_reference'] ?? null,
            'vin' => $vin,
            'vehicle' => $vehicleData,
            'legal_mentions' => BelgianInvoice::legalMentions($regime),
            'structured_reference' => $reference,
            'epc_payload' => $epc['payload'] !== '' ? $epc['payload'] : null,
            'epc_errors' => $epc['errors'],
            'original_invoice_id' => isset($invoice['original_invoice_id'])
                ? (int) $invoice['original_invoice_id'] : null,
            'peppol_status' => \GaragePro\Services\PeppolService::normalizeStatus(
                $invoice['peppol_status'] ?? null
            ),
            'archive' => [
                'retain_until' => $issueDate !== '' ? BelgianInvoice::retainUntil($issueDate) : null,
                'archive_hash' => $invoice['archive_hash'] ?? null,
                'issued_at' => $invoice['issued_at'] ?? null,
            ],
        ];
    }

    /**
     * GET /api/v1/invoices/archive-export?year=2026&format=json|csv
     * 10-jaar archief-export van uitgegeven facturen (geen concepten).
     */
    public function archiveExport(): Response
    {
        $this->requirePermission('invoice', 'archive_export');
        $year = (int) ($this->getRequest()->getQuery('year') ?? date('Y'));
        if ($year < 2000 || $year > 2100) {
            return $this->error('Ongeldig jaar', 'VALIDATION_ERROR', [], 422);
        }
        $format = (string) ($this->getRequest()->getQuery('format') ?? 'json');
        if (!in_array($format, ['json', 'csv'], true)) {
            return $this->error('format moet json of csv zijn', 'VALIDATION_ERROR', [], 422);
        }
        $invoices = Database::fetchAll(
            "SELECT i.*, c.name AS customer_name, c.company_name AS customer_company,
                    c.vat_number AS customer_vat
             FROM invoices i
             LEFT JOIN customers c ON c.id = i.customer_id
             WHERE YEAR(i.issue_date) = ? AND i.payment_status <> 'concept'
               AND i.invoice_number NOT LIKE 'CONCEPT-%'
               AND i.deleted_at IS NULL
             ORDER BY i.invoice_number ASC",
            [$year]
        );
        $numbers = array_column($invoices, 'invoice_number');
        $numbering = BelgianInvoice::numberingCheck(array_map('strval', $numbers));
        if ($format === 'csv') {
            $rows = [[
                'invoice_number', 'type', 'issue_date', 'service_date', 'due_date',
                'customer', 'customer_vat', 'subtotal_excl_vat', 'vat_amount',
                'total_incl_vat', 'vat_regime', 'structured_reference',
                'payment_status', 'peppol_status', 'archive_hash', 'retain_until',
            ]];
            foreach ($invoices as $inv) {
                $rows[] = [
                    $inv['invoice_number'], $inv['type'], $inv['issue_date'],
                    $inv['service_date'] ?? '', $inv['due_date'],
                    ($inv['customer_company'] ?: $inv['customer_name'] ?? ''),
                    $inv['customer_vat'] ?? '', $inv['subtotal'], $inv['vat_amount'],
                    $inv['total'], $inv['vat_regime'] ?? 'standaard',
                    $inv['structured_reference'] ?? '', $inv['payment_status'],
                    $inv['peppol_status'] ?? '', $inv['archive_hash'] ?? '',
                    BelgianInvoice::retainUntil((string) $inv['issue_date']),
                ];
            }
            $csv = "\xEF\xBB\xBF";
            foreach ($rows as $row) {
                // Csv::row neutraliseert formule-injectie (=cmd e.d.
                // in klantnaam) zoals alle andere exports.
                $csv .= \GaragePro\Utils\Csv::row($row) . "\r\n";
            }
            return (new Response())->csv($csv, "factuurarchief-{$year}.csv");
        }
        $items = [];
        foreach ($invoices as $inv) {
            $inv['lines'] = Database::fetchAll(
                'SELECT description, quantity, unit_price, vat_percentage
                 FROM invoice_lines WHERE invoice_id = ? ORDER BY id',
                [(int) $inv['id']]
            );
            $inv['retain_until'] = BelgianInvoice::retainUntil((string) $inv['issue_date']);
            $items[] = $inv;
        }
        return $this->success([
            'year' => $year,
            'count' => count($items),
            'numbering' => $numbering,
            'invoices' => $items,
        ]);
    }

    /**
     * Creditnota-cap (puur/testbaar): het totaal aan creditnota's
     * mag het factuurtotaal nooit overschrijden (geen meerdere
     * volledige creditnota's op één factuur).
     */
    public static function creditCapExceeded(
        float $originalTotal,
        float $alreadyCredited,
        float $newCredit
    ): bool {
        return round($alreadyCredited + $newCredit, 2) > round($originalTotal, 2) + 0.005;
    }

    /**
     * POST /api/v1/invoices/{id}/credit-note
     * Maakt een concept-creditnota gekoppeld aan de originele factuur,
     * met dezelfde lijnen (positieve bedragen, type creditnota).
     */
    public function creditNote(): Response
    {
        $this->requirePermission('invoice', 'store');
        $id = (int) $this->getRequest()->getParam('id');
        $original = $this->getRepo()->findById($id);
        if (!$original) {
            return $this->notFound('Factuur niet gevonden');
        }
        if (
            ($original['type'] ?? '') !== 'factuur'
            || in_array($original['payment_status'] ?? '', ['concept', 'geannuleerd'], true)
        ) {
            return $this->error(
                'Alleen een uitgegeven factuur kan gecrediteerd worden',
                'VALIDATION_ERROR',
                [],
                422
            );
        }
        $lines = Database::fetchAll(
            'SELECT description, quantity, unit_price, vat_percentage
             FROM invoice_lines WHERE invoice_id = ? ORDER BY id',
            [$id]
        );
        try {
            Database::beginTransaction();
            try {
                // Lock origineel + tel bestaande creditnota's binnen
                // dezelfde transactie (race-veilig tegen dubbele
                // volledige creditnota's).
                $lockedOriginal = Database::fetchOne(
                    'SELECT total FROM invoices WHERE id = ? FOR UPDATE',
                    [$id]
                );
                $credited = Database::fetchOne(
                    "SELECT COALESCE(SUM(total), 0) AS credited FROM invoices
                     WHERE original_invoice_id = ? AND type = 'creditnota'
                       AND COALESCE(payment_status, 'concept') <> 'geannuleerd'
               AND deleted_at IS NULL",
                    [$id]
                );
                if (
                    self::creditCapExceeded(
                        (float) ($lockedOriginal['total'] ?? $original['total']),
                        (float) ($credited['credited'] ?? 0),
                        (float) $original['total']
                    )
                ) {
                    Database::rollback();
                    return $this->error(
                        'Creditnota zou het factuurtotaal overschrijden; '
                        . 'er is al (deels) gecrediteerd',
                        'CREDIT_LIMIT_EXCEEDED',
                        [],
                        422
                    );
                }
                $today = date('Y-m-d');
                Database::execute(
                    'INSERT INTO invoices
                        (invoice_number, type, customer_id, workorder_id, subtotal,
                         vat_amount, total, payment_status, issue_date, due_date,
                         service_date, vat_regime, original_invoice_id, notes, vin,
                         buyer_reference, purchase_order_reference)
                     VALUES (?, ?, ?, NULL, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
                    [
                        'TMP-' . bin2hex(random_bytes(8)),
                        'creditnota',
                        $original['customer_id'],
                        $original['subtotal'],
                        $original['vat_amount'],
                        $original['total'],
                        'concept',
                        $today,
                        $today,
                        $original['service_date'] ?? null,
                        $original['vat_regime'] ?? 'standaard',
                        $id,
                        'Creditnota bij factuur ' . $original['invoice_number'],
                        $original['vin'] ?? null,
                        // GP-066: creditnota erft de klantreferentie,
                        // anders faalt ook zij op R003.
                        $original['buyer_reference'] ?? null,
                        $original['purchase_order_reference'] ?? null,
                    ]
                );
                $creditId = (int) Database::getInstance()->lastInsertId();
                // GP-006: ook een concept-creditnota krijgt pas bij
                // uitgifte een definitief nummer + OGM.
                Database::execute(
                    'UPDATE invoices SET invoice_number = ?, structured_reference = NULL WHERE id = ?',
                    [CompanySettings::conceptNumber($creditId), $creditId]
                );
                foreach ($lines as $line) {
                    Database::execute(
                        'INSERT INTO invoice_lines
                            (invoice_id, description, quantity, unit_price, vat_percentage)
                         VALUES (?, ?, ?, ?, ?)',
                        [
                            $creditId, $line['description'], $line['quantity'],
                            $line['unit_price'], $line['vat_percentage'],
                        ]
                    );
                }
                Database::commit();
            } catch (\Throwable $e) {
                Database::rollback();
                throw $e;
            }
        } catch (\Exception $e) {
            return $this->handleInternalError('Creditnota aanmaken mislukt', $e);
        }
        $item = $this->getInvoiceService()->findByIdWithRelations($creditId);
        return $this->success($item ?? ['id' => $creditId], 201);
    }
}
