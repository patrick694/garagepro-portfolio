<?php

declare(strict_types=1);

namespace GaragePro\Controllers;

use GaragePro\Core\Controller;
use GaragePro\Core\Database;
use GaragePro\Core\GenericRepository;
use GaragePro\Core\Response;
use GaragePro\Utils\Vin;

/**
 * GarageRegisterController — Wettelijk verplicht immutable register
 *
 * - Records kunnen NIET verwijderd worden
 * - Wijzigingen worden gelogd in garage_register_audit
 * - Vergrendelde records (is_locked=1) kunnen niet meer gewijzigd worden
 * - Chassisnummer (chassis_number, alias vin) is verplicht en moet
 *   een geldig ISO 3779-VIN zijn (422 zonder/met ongeldig nummer);
 *   respons en export bevatten naast chassis_number ook vin.
 */
class GarageRegisterController extends Controller
{
    private GenericRepository $repo;

    private array $allowedColumns = [
        'sequence_number', 'date_in', 'date_out', 'license_plate',
        'chassis_number', 'vat_number_contractor', 'code',
        'invoice_number', 'description', 'is_locked',
        'entry_type', 'correction_of_id',
    ];

    public function __construct(?\GaragePro\Core\Request $request = null)
    {
        parent::__construct($request);
        $this->repo = new GenericRepository('garage_register', $this->allowedColumns, [
            'license_plate', 'chassis_number', 'invoice_number', 'description',
        ]);
    }

    /**
     * Accepteer `vin` als alias van chassis_number en normaliseer
     * (uppercase). chassis_number blijft de canonieke kolomnaam.
     *
     * @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    public static function normalizeVinAlias(array $data): array
    {
        if (empty($data['chassis_number']) && !empty($data['vin'])) {
            $data['chassis_number'] = $data['vin'];
        }
        unset($data['vin']);
        if (!empty($data['chassis_number']) && is_scalar($data['chassis_number'])) {
            $data['chassis_number'] = Vin::normalize((string) $data['chassis_number']);
        }
        return $data;
    }

    /**
     * Voeg vin-alias + controlecijfer-velden toe aan een registerrij.
     *
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    public static function decorateRow(array $row): array
    {
        $row['vin'] = Vin::normalize(
            is_scalar($row['chassis_number'] ?? null) ? (string) $row['chassis_number'] : null
        );
        $decorated = Vin::decorate(['vin' => $row['vin']]);
        $row['vin_check_digit_valid'] = $decorated['vin_check_digit_valid'];
        $row['vin_warning'] = $decorated['vin_warning'];
        return $row;
    }

    /**
     * Valideer een register-entry (puur, testbaar zonder DB).
     * Zonder deze controle gaf bv. een tekstuele code een 500
     * (code is een tinyint-kolom) in plaats van een nette 422.
     *
     * @param array<string, mixed> $data
     * @return array<string, string> veld => melding (leeg = geldig)
     */
    public static function validateEntry(array $data, bool $isNew): array
    {
        $errors = [];
        $required = $isNew ? ['date_in', 'license_plate', 'chassis_number', 'code'] : [];
        foreach ($required as $field) {
            if (!isset($data[$field]) || (is_string($data[$field]) && trim($data[$field]) === '')) {
                $errors[$field] = "{$field} is verplicht";
            }
        }
        foreach (['date_in', 'date_out'] as $field) {
            if (!empty($data[$field])) {
                $value = is_string($data[$field]) ? $data[$field] : '';
                $parsed = \DateTimeImmutable::createFromFormat('Y-m-d', $value);
                if ($parsed === false || $parsed->format('Y-m-d') !== $value) {
                    $errors[$field] = "{$field} moet een geldige datum zijn (JJJJ-MM-DD)";
                }
            }
        }
        if (
            empty($errors['date_in']) && empty($errors['date_out'])
            && !empty($data['date_in']) && !empty($data['date_out'])
            && (string) $data['date_out'] < (string) $data['date_in']
        ) {
            $errors['date_out'] = 'date_out mag niet voor date_in liggen';
        }
        // Wettelijke vermelding: chassisnummer verplicht + ISO 3779.
        // (Bij update/correctie wordt de samengevoegde rij gevalideerd,
        // dus een legacy-ongeldig nummer moet dan meteen rechtgezet worden.)
        if (!empty($data['chassis_number'])) {
            $vinError = Vin::errorMessage(
                is_scalar($data['chassis_number']) ? (string) $data['chassis_number'] : null,
                'Chassisnummer (VIN)'
            );
            if ($vinError !== null) {
                $errors['chassis_number'] = $vinError;
                $errors['vin'] = $vinError;
            }
        }
        $maxLengths = [
            'license_plate' => 15,
            'chassis_number' => 25,
            'vat_number_contractor' => 25,
            'invoice_number' => 30,
        ];
        foreach ($maxLengths as $field => $max) {
            if (isset($data[$field])) {
                if (!is_string($data[$field]) && !is_numeric($data[$field])) {
                    $errors[$field] = "{$field} moet tekst zijn";
                } elseif (mb_strlen((string) $data[$field]) > $max) {
                    $errors[$field] = "{$field} mag max. {$max} tekens bevatten";
                }
            }
        }
        if (isset($data['code']) && $data['code'] !== '') {
            $code = $data['code'];
            $codeOk = (is_int($code) || (is_string($code) && preg_match('/^-?\d+$/', $code) === 1))
                && (int) $code >= 0 && (int) $code <= 127;
            if (!$codeOk) {
                $errors['code'] = 'code moet een geheel getal tussen 0 en 127 zijn';
            }
        }
        if (isset($data['description']) && !is_string($data['description'])) {
            $errors['description'] = 'description moet tekst zijn';
        }
        return $errors;
    }

    /**
     * GET /api/v1/garage-register — lijst met paginatie
     */
    public function index(): Response
    {
        try {
            $this->requirePermission('garage_register', 'index');
            $pagination = $this->getPaginationParams();

            $filters = [];
            if ($code = $this->getRequest()->getQuery('code')) {
                $filters['code'] = $code;
            }
            if ($search = $this->getRequest()->getQuery('search')) {
                $filters['search'] = $search;
            }

            if ($this->getRequest()->getQuery('all') === '1') {
                $this->requireRole('admin');
                $items = array_map(
                    static fn(array $row): array => self::decorateRow($row),
                    $this->repo->findAll()
                );
                return $this->success(['items' => $items, 'total' => count($items)]);
            }

            $data = $this->repo->paginateFiltered($pagination['page'], $pagination['per_page'], $filters);
            if (isset($data['items']) && is_array($data['items'])) {
                $data['items'] = array_map(
                    static fn(array $row): array => self::decorateRow($row),
                    $data['items']
                );
            }
            return $this->success($data);
        } catch (\GaragePro\Exceptions\AuthorizationException $e) {
            throw $e;
        } catch (\Exception $e) {
            $this->logger->error('GarageRegister index error', ['error' => $e->getMessage()]);
            return $this->error('Interne fout', 'INTERNAL_ERROR', [], 500);
        }
    }

    /**
     * GET /api/v1/garage-register/{id}
     */
    public function show(): Response
    {
        try {
            $this->requirePermission('garage_register', 'show');
            $id = (int)$this->getRequest()->getParam('id');
            $item = $this->repo->findById($id);

            if (!$item) {
                return $this->notFound('Garageregister entry niet gevonden');
            }

            return $this->success(self::decorateRow($item));
        } catch (\GaragePro\Exceptions\AuthorizationException $e) {
            throw $e;
        } catch (\Exception $e) {
            return $this->error('Interne fout', 'INTERNAL_ERROR', [], 500);
        }
    }

    /**
     * Advisory lock rond MAX(sequence_number)+1: de unique index
     * voorkomt dubbels maar gaf een 500 bij gelijktijdige invoer;
     * serialiseren geeft elke invoer netjes het volgende nummer.
     */
    private function acquireSequenceLock(): void
    {
        $row = Database::fetchOne("SELECT GET_LOCK('garage_register_seq', 10) AS locked");
        if ((int) ($row['locked'] ?? 0) !== 1) {
            throw new \RuntimeException('Registerboek is bezet; probeer opnieuw');
        }
    }

    private function releaseSequenceLock(): void
    {
        try {
            Database::fetchOne("SELECT RELEASE_LOCK('garage_register_seq') AS released");
        } catch (\Throwable) {
            // Lock vervalt sowieso bij einde van de sessie.
        }
    }

    /**
     * POST /api/v1/garage-register — nieuw record + audit trail
     */
    public function store(): Response
    {
        try {
            $user = $this->requirePermission('garage_register', 'store');
            $data = $this->getRequest()->getJson();
            if ($unknownError = $this->unknownFieldsError($data, [...$this->allowedColumns, 'vin'])) {
                return $unknownError;
            }
            $data = self::normalizeVinAlias($data);
            if ($errors = self::validateEntry($data, true)) {
                return $this->error('Validatie mislukt', 'VALIDATION_ERROR', $errors, 422);
            }
            $data['code'] = (int) $data['code'];

            $data['entry_type'] = 'entry';
            unset($data['is_locked']); // alleen via lock-endpoint

            Database::beginTransaction();
            try {
                $this->acquireSequenceLock();
                // Doorlopende nummering is server-side: een client-nummer
                // wordt genegeerd zodat er nooit gaten/dubbels ontstaan.
                $max = Database::fetchOne(
                    'SELECT MAX(sequence_number) as max_seq FROM garage_register'
                );
                $data['sequence_number'] = ((int) ($max['max_seq'] ?? 0)) + 1;
                $id = $this->repo->create($data);
                // Audit trail
                $this->audit($id, 'created', $user['name'] ?? $user['email'] ?? 'system', null, $data);
                Database::commit();
            } finally {
                $this->releaseSequenceLock();
            }

            return $this->success([
                'id' => $id,
                'sequence_number' => $data['sequence_number'],
                'chassis_number' => $data['chassis_number'],
                'vin' => $data['chassis_number'],
            ], 201);
        } catch (\GaragePro\Exceptions\AuthorizationException $e) {
            throw $e;
        } catch (\Exception $e) {
            Database::rollback();
            return $this->handleInternalError('GarageRegister store error', $e);
        }
    }

    /**
     * PUT /api/v1/garage-register/{id} — update met audit trail (niet als locked)
     */
    public function update(): Response
    {
        try {
            $user = $this->requirePermission('garage_register', 'update');
            $id = (int)$this->getRequest()->getParam('id');
            $data = $this->getRequest()->getJson();
            if ($unknownError = $this->unknownFieldsError($data, [...$this->allowedColumns, 'vin'])) {
                return $unknownError;
            }
            $data = self::normalizeVinAlias($data);

            $existing = $this->repo->findById($id);
            if (!$existing) {
                return $this->notFound('Garageregister entry niet gevonden');
            }

            if ($existing['is_locked']) {
                return $this->error(
                    'Dit record is afgesloten en onwijzigbaar; corrigeer via een tegenboeking',
                    'LOCKED',
                    [],
                    403
                );
            }
            if ($errors = self::validateEntry(array_merge($existing, $data), false)) {
                return $this->error('Validatie mislukt', 'VALIDATION_ERROR', $errors, 422);
            }
            if (isset($data['code'])) {
                $data['code'] = (int) $data['code'];
            }
            unset($data['sequence_number'], $data['entry_type'], $data['correction_of_id'], $data['is_locked']);

            Database::beginTransaction();
            $lockedRow = Database::fetchOne(
                'SELECT is_locked FROM garage_register WHERE id = ? FOR UPDATE',
                [$id]
            );
            if (!$lockedRow || (int) $lockedRow['is_locked'] === 1) {
                Database::rollback();
                return $this->error(
                    'Dit record is afgesloten en onwijzigbaar; corrigeer via een tegenboeking',
                    'LOCKED',
                    [],
                    403
                );
            }
            $this->repo->updateRecord($id, $data);

            // Audit trail
            $this->audit($id, 'updated', $user['name'] ?? $user['email'] ?? 'system', $existing, $data);

            Database::commit();

            return $this->success(['id' => $id, 'message' => 'Garageregister bijgewerkt']);
        } catch (\GaragePro\Exceptions\AuthorizationException $e) {
            throw $e;
        } catch (\Exception $e) {
            Database::rollback();
            return $this->handleInternalError('GarageRegister update error', $e);
        }
    }

    /**
     * PATCH /api/v1/garage-register/{id}/lock — vergrendel record (onherroepelijk)
     */
    public function lock(): Response
    {
        try {
            $user = $this->requirePermission('garage_register', 'update');
            $id = (int)$this->getRequest()->getParam('id');

            $existing = $this->repo->findById($id);
            if (!$existing) {
                return $this->notFound('Garageregister entry niet gevonden');
            }

            Database::beginTransaction();

            $claim = Database::execute(
                'UPDATE garage_register SET is_locked = 1, locked_at = NOW() WHERE id = ? AND is_locked = 0',
                [$id]
            );
            if ($claim->rowCount() === 0) {
                Database::rollback();
                return $this->error('Record is al vergrendeld', 'LOCKED', [], 409);
            }
            $this->audit($id, 'locked', $user['name'] ?? $user['email'] ?? 'system', $existing, ['is_locked' => 1]);

            Database::commit();

            return $this->success(['id' => $id, 'message' => 'Record vergrendeld']);
        } catch (\GaragePro\Exceptions\AuthorizationException $e) {
            throw $e;
        } catch (\Exception $e) {
            Database::rollback();
            return $this->error('Interne fout', 'INTERNAL_ERROR', [], 500);
        }
    }

    /**
     * GET /api/v1/garage-register/{id}/audit — audit trail ophalen
     */
    public function getAudit(): Response
    {
        try {
            $this->requirePermission('garage_register', 'show');
            $id = (int)$this->getRequest()->getParam('id');

            $trail = Database::fetchAll(
                "SELECT * FROM garage_register_audit WHERE register_id = ? ORDER BY created_at DESC",
                [$id]
            );

            return $this->success($trail);
        } catch (\GaragePro\Exceptions\AuthorizationException $e) {
            throw $e;
        } catch (\Exception $e) {
            return $this->error('Interne fout', 'INTERNAL_ERROR', [], 500);
        }
    }

    /**
     * DELETE is NOT allowed — garageregister is wettelijk verplicht immutable.
     */
    public function destroy(): Response
    {
        return $this->error(
            'Garageregister records mogen niet verwijderd worden (wettelijke verplichting)',
            'NOT_ALLOWED',
            [],
            403
        );
    }


    /**
     * POST /api/v1/garage-register/{id}/correction
     * Correctie via tegenboeking: nieuwe doorlopend genummerde entry
     * die naar het origineel verwijst; het origineel blijft staan.
     * Body: te corrigeren velden + verplichte "reason".
     */
    public function correction(): Response
    {
        try {
            $user = $this->requirePermission('garage_register', 'store');
            $id = (int) $this->getRequest()->getParam('id');
            $data = $this->getRequest()->getJson();
            if (
                $unknownError = $this->unknownFieldsError(
                    $data,
                    [...$this->allowedColumns, 'reason', 'vin']
                )
            ) {
                return $unknownError;
            }
            $reason = trim((string) ($data['reason'] ?? ''));
            if ($reason === '') {
                return $this->error(
                    'Reden voor de correctie (reason) is verplicht',
                    'VALIDATION_ERROR',
                    [],
                    422
                );
            }
            $existing = $this->repo->findById($id);
            if (!$existing) {
                return $this->notFound('Garageregister entry niet gevonden');
            }
            $data = self::normalizeVinAlias($data);
            unset($data['reason'], $data['sequence_number'], $data['is_locked']);
            if ($errors = self::validateEntry(array_merge($existing, $data), false)) {
                return $this->error('Validatie mislukt', 'VALIDATION_ERROR', $errors, 422);
            }
            $entry = [
                'date_in' => $data['date_in'] ?? $existing['date_in'],
                'date_out' => $data['date_out'] ?? $existing['date_out'],
                'license_plate' => $data['license_plate'] ?? $existing['license_plate'],
                'chassis_number' => $data['chassis_number'] ?? $existing['chassis_number'],
                'vat_number_contractor' => $data['vat_number_contractor']
                    ?? $existing['vat_number_contractor'],
                'code' => $data['code'] ?? $existing['code'],
                'invoice_number' => $data['invoice_number'] ?? $existing['invoice_number'],
                'description' => trim(
                    'Correctie op #' . $existing['sequence_number'] . ': ' . $reason
                    . (isset($data['description']) ? ' — ' . $data['description'] : '')
                ),
                'entry_type' => 'correction',
                'correction_of_id' => $id,
                'is_locked' => 1,
            ];
            Database::beginTransaction();
            try {
                $this->acquireSequenceLock();
                $max = Database::fetchOne(
                    'SELECT MAX(sequence_number) as max_seq FROM garage_register'
                );
                $entry['sequence_number'] = ((int) ($max['max_seq'] ?? 0)) + 1;
                $newId = $this->repo->create($entry);
                Database::execute(
                    'UPDATE garage_register SET locked_at = NOW() WHERE id = ?',
                    [$newId]
                );
                $this->audit(
                    $newId,
                    'correction',
                    $user['name'] ?? $user['email'] ?? 'system',
                    $existing,
                    $entry
                );
                Database::commit();
            } catch (\Throwable $e) {
                Database::rollback();
                throw $e;
            } finally {
                $this->releaseSequenceLock();
            }
            return $this->success([
                'id' => $newId,
                'sequence_number' => $entry['sequence_number'],
                'correction_of_id' => $id,
                'entry_type' => 'correction',
            ], 201);
        } catch (\GaragePro\Exceptions\AuthorizationException $e) {
            throw $e;
        } catch (\Exception $e) {
            return $this->handleInternalError('GarageRegister correction error', $e);
        }
    }

    /**
     * GET /api/v1/garage-register/export?format=json|csv
     * Volledige export in volgnummer-volgorde + nummeringscontrole.
     */
    public function export(): Response
    {
        $this->requirePermission('garage_register', 'export');
        $format = (string) ($this->getRequest()->getQuery('format') ?? 'json');
        if (!in_array($format, ['json', 'csv'], true)) {
            return $this->error('format moet json of csv zijn', 'VALIDATION_ERROR', [], 422);
        }
        $items = array_map(
            static fn(array $row): array => self::decorateRow($row),
            Database::fetchAll('SELECT * FROM garage_register ORDER BY sequence_number ASC')
        );
        if ($format === 'csv') {
            return (new Response())->csv(self::toCsv($items), 'garageregister.csv');
        }
        $sequences = array_map(
            static fn(array $row): int => (int) $row['sequence_number'],
            $items
        );
        $gaps = [];
        if ($sequences !== []) {
            $present = array_flip($sequences);
            for ($i = min($sequences); $i <= max($sequences); $i++) {
                if (!isset($present[$i])) {
                    $gaps[] = $i;
                }
            }
        }
        return $this->success([
            'items' => $items,
            'total' => count($items),
            'numbering' => ['gaps' => $gaps, 'continuous' => $gaps === []],
        ]);
    }

    /**
     * CSV-export (puur, testbaar): puntkomma, UTF-8 BOM voor Excel.
     *
     * @param array<int, array<string, mixed>> $items
     */
    public static function toCsv(array $items): string
    {
        $columns = [
            'sequence_number', 'entry_type', 'correction_of_id', 'date_in',
            'date_out', 'license_plate', 'chassis_number', 'vin',
            'vat_number_contractor', 'code', 'invoice_number',
            'description', 'is_locked', 'locked_at', 'created_at',
        ];
        $csv = "\xEF\xBB\xBF" . implode(';', $columns) . "\r\n";
        foreach ($items as $item) {
            // vin-alias ook in CSV, ook als de caller alleen
            // chassis_number aanlevert.
            $item['vin'] = $item['vin'] ?? ($item['chassis_number'] ?? '');
            $values = [];
            foreach ($columns as $column) {
                $values[] = $item[$column] ?? '';
            }
            $csv .= \GaragePro\Utils\Csv::row($values) . "\r\n";
        }
        return $csv;
    }

    /**
     * Write audit trail entry.
     */
    private function audit(int $registerId, string $action, string $changedBy, ?array $oldValues, ?array $newValues): void
    {
        Database::execute(
            "INSERT INTO garage_register_audit (register_id, action, changed_by, old_values, new_values, ip_address)
             VALUES (?, ?, ?, ?, ?, ?)",
            [
                $registerId,
                $action,
                $changedBy,
                $oldValues ? json_encode($oldValues) : null,
                $newValues ? json_encode($newValues) : null,
                $_SERVER['REMOTE_ADDR'] ?? null,
            ]
        );
    }
}
