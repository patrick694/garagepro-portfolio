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
use GaragePro\Services\CompanySettings;
use GaragePro\Services\CodaService;
use GaragePro\Services\InvoiceService;
use GaragePro\Validators\InvoiceValidator;

class InvoiceController extends ResourceController
{
    protected string $table = 'invoices';
    protected string $entityName = 'Factuur';
    protected string $resourceName = 'invoice';
    protected ?string $validatorClass = InvoiceValidator::class;
    protected array $filterableColumns = ['type', 'payment_status', 'customer_id', 'tracked_status'];
    protected array $searchColumns = ['id', 'invoice_number', 'customer_id', 'workorder_id', 'notes'];
    protected array $allowedColumns = [
        'invoice_number', 'type', 'customer_id', 'workorder_id',
        'subtotal', 'vat_amount', 'total', 'payment_status', 'payment_type',
        'issue_date', 'due_date', 'paid_date', 'sent_date',
        'notes', 'tracked_status',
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
    public static function computeManualTotals(?array $lines, float $subtotal, float $vatAmount): array
    {
        if ($lines !== null && $lines !== []) {
            return CompanySettings::totalsFromLines($lines);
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
                        && (!is_numeric($line['vat_percentage'])
                            || (float) $line['vat_percentage'] < 0
                            || (float) $line['vat_percentage'] > 100))
                ) {
                    return $this->error('Ongeldige factuurlijn', 'VALIDATION_ERROR', [], 422);
                }
            }
        }
        unset($data['lines'], $data['total'], $data['total_amount'], $data['invoice_number']);

        // Handmatige factuur start altijd als concept; betaald/verstuurd
        // kan alleen via de statusovergangen in update().
        $data['payment_status'] = 'concept';
        $data['paid_date'] = null;
        $data['sent_date'] = null;
        $data['type'] = $data['type'] ?? 'factuur';
        $data['issue_date'] = $data['issue_date'] ?? date('Y-m-d');
        $data['due_date'] = $data['due_date']
            ?? date('Y-m-d', (int) strtotime($data['issue_date'] . ' +' . CompanySettings::paymentDays() . ' days'));

        $totals = self::computeManualTotals(
            $lines,
            (float) ($data['subtotal'] ?? 0),
            (float) ($data['vat_amount'] ?? 0)
        );
        $data['subtotal'] = $totals['subtotal'];
        $data['vat_amount'] = $totals['vat_amount'];
        $data['total'] = $totals['total'];

        if ($validationError = $this->validatePayload($data, true)) {
            return $validationError;
        }

        // Werkorder-koppeling: zelfde guards als createFromWorkOrder
        // (uniciteit + alleen afgerond werkorder, klant moet matchen).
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
            if (($wo['status'] ?? '') !== 'COMPLETED') {
                return $this->error(
                    'Alleen een afgerond werkorder (COMPLETED) kan gefactureerd worden',
                    'VALIDATION_ERROR',
                    [],
                    422
                );
            }
            $existing = Database::fetchOne(
                "SELECT COUNT(*) AS c FROM invoices WHERE workorder_id = ? AND payment_status <> 'geannuleerd'",
                [(int) $data['workorder_id']]
            );
            if ((int) ($existing['c'] ?? 0) > 0) {
                return $this->error('Dit werkorder is al gefactureerd', 'VALIDATION_ERROR', [], 422);
            }
        }

        try {
            Database::beginTransaction();
            try {
                // Server-nummer: tijdelijk uniek, daarna yy-id (zoals InvoiceService)
                $data['invoice_number'] = 'TMP-' . bin2hex(random_bytes(8));
                $id = (int) $this->getRepo()->create($data);
                Database::execute(
                    'UPDATE invoices SET invoice_number = ? WHERE id = ?',
                    [CompanySettings::invoiceNumber($id), $id]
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
                if (!empty($data['workorder_id'])) {
                    InvoiceService::markWorkorderInvoiced((int) $data['workorder_id']);
                }
                Database::commit();
            } catch (\Throwable $e) {
                Database::rollback();
                throw $e;
            }
            $item = $this->getInvoiceService()->findByIdWithRelations($id);
            return $this->success($item ?? ['id' => $id], 201);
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
            // Verstuurde/open factuur: factuurdatum en verzenddatum liggen
            // vast; betaaldatum alleen via de overgang naar betaald.
            unset($data['issue_date']);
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
        if (($existing['payment_status'] ?? '') !== 'concept') {
            unset($data['customer_id'], $data['type']);
        }
        if ($validationError = $this->validatePayload($data, false)) {
            return $validationError;
        }
        try {
            Database::beginTransaction();
            try {
                if (!empty($data)) {
                    $this->getRepo()->updateRecord($id, $data);
                }
                $this->recalculateTotals($id);
                // Handmatig op betaald zetten boekt ook in het kasboek
                // (CODA-boekingen doen dat al; zonder dit ontbreekt de
                // ontvangst in het kasboek). Alleen het restbedrag:
                // wat al via CODA of een eerdere handmatige boeking
                // binnenkwam, wordt niet nog eens geboekt (een
                // CODA-deelbetaling + handmatig betaald boekte vroeger
                // deel + volledig totaal). Komt de banktransactie later
                // alsnog via CODA binnen, dan koppelt CodaService die
                // aan deze boeking i.p.v. dubbel te boeken.
                if ($to === 'betaald' && $from !== 'betaald') {
                    $fresh = $this->getRepo()->findById($id) ?? $existing;
                    $ref = (string) ($fresh['invoice_number'] ?? ('#' . $id));
                    $manualNet = Database::fetchOne(
                        "SELECT COALESCE(SUM(CASE WHEN type = 'uit' THEN -amount ELSE amount END), 0) AS net
                         FROM cashbook_entries
                         WHERE reference = ? AND category = 'factuur_betaling' AND deleted_at IS NULL",
                        [$ref]
                    );
                    $codaPaid = Database::fetchOne(
                        'SELECT COALESCE(SUM(amount), 0) AS paid FROM coda_transactions
                         WHERE matched_invoice_id = ? AND is_reconciled = 1 AND amount > 0',
                        [$id]
                    );
                    // Een aan CODA gekoppelde handmatige boeking zit in
                    // beide sommen; tel hem één keer (via CODA).
                    $linkedManual = Database::fetchOne(
                        "SELECT COALESCE(SUM(cb.amount), 0) AS linked
                         FROM cashbook_entries cb
                         JOIN coda_transactions ct ON ct.cashbook_entry_id = cb.id
                         WHERE cb.reference = ? AND cb.category = 'factuur_betaling'
                           AND cb.type = 'in' AND cb.deleted_at IS NULL
                           AND ct.is_reconciled = 1",
                        [$ref]
                    );
                    $alreadyBooked = (float) ($manualNet['net'] ?? 0)
                        + (float) ($codaPaid['paid'] ?? 0)
                        - (float) ($linkedManual['linked'] ?? 0);
                    $remaining = CodaService::remainingBookingAmount(
                        (float) ($fresh['total'] ?? 0),
                        $alreadyBooked
                    );
                    if ($remaining > 0) {
                        Database::execute(
                            'INSERT INTO cashbook_entries
                                (date, type, amount, description, category, reference, payment_method, created_at)
                             VALUES (?, ?, ?, ?, ?, ?, ?, NOW())',
                            [
                                $data['paid_date'] ?? $fresh['paid_date'] ?? date('Y-m-d'),
                                'in',
                                $remaining,
                                'Betaling factuur ' . $ref,
                                'factuur_betaling',
                                $ref,
                                (string) ($data['payment_type'] ?? $fresh['payment_type'] ?? 'bank'),
                            ]
                        );
                    }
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
                $this->getRepo()->deleteRecord($id);
                // Verwijderen van de enige factuur: werkorder terug naar
                // COMPLETED (zelfde transactie als de delete).
                if (!empty($existing['workorder_id'])) {
                    InvoiceService::releaseWorkorderIfNoActiveInvoice((int) $existing['workorder_id']);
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
        $totals = CompanySettings::totalsFromLines($lines);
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
}
