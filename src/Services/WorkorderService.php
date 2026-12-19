<?php

declare(strict_types=1);

namespace GaragePro\Services;

use GaragePro\Core\Database;
use GaragePro\Core\GenericRepository;
use GaragePro\Core\Service;
use GaragePro\Exceptions\ResourceNotFoundException;
use GaragePro\Exceptions\ValidationException;
use GaragePro\Validators\WorkorderValidator;

class WorkorderService extends Service
{
    private GenericRepository $repository;
    private WorkorderStatusService $statusService;

    public function __construct(
        ?GenericRepository $repository = null,
        ?WorkorderStatusService $statusService = null
    ) {
        parent::__construct();

        $this->repository = $repository ?? new GenericRepository('workorders', [
            'workorder_number', 'customer_id', 'customer_name', 'vehicle_id', 'vehicle_info',
            'description', 'status', 'priority', 'assigned_to', 'monteur_name',
            'estimated_hours', 'actual_hours', 'estimated_cost', 'actual_cost',
            'start_date', 'planned_date', 'estimated_completion_date', 'actual_completion_date',
            'completed_date', 'notes', 'km_in', 'km_out',
        ], [
            'id', 'workorder_number', 'customer_id', 'description', 'customer_name', 'vehicle_info',
        ]);

        $this->statusService = $statusService ?? new WorkorderStatusService();
    }

    public function create(array $data): int
    {
        $validator = new WorkorderValidator(true);
        if (!$validator->validate($data)) {
            throw new ValidationException('Validatie mislukt');
        }

        $data['status'] = 'OPEN';
        // Nummer + completed_date zijn server-side.
        unset($data['workorder_number'], $data['completed_date']);
        if (isset($data['priority'])) {
            $p = strtoupper((string) $data['priority']);
            $data['priority'] = $p === 'NORMAL' ? 'MEDIUM' : $p;
        }
        if (!empty($data['vehicle_id']) && !empty($data['customer_id'])) {
            $veh = Database::fetchOne('SELECT customer_id FROM vehicles WHERE id = ?', [(int)$data['vehicle_id']]);
            if ($veh && !empty($veh['customer_id']) && (int)$veh['customer_id'] !== (int)$data['customer_id']) {
                throw new ValidationException('Voertuig hoort niet bij deze klant');
            }
        }

        $data['workorder_number'] = $this->generateWorkorderNumber();

        $id = null;
        for ($attempt = 0; $attempt < 3 && !$id; $attempt++) {
            try {
                $id = $this->repository->create($data);
            } catch (\GaragePro\Exceptions\DatabaseException $e) {
                // Alleen een nummer-race (duplicate) is retry-baar;
                // andere DB-fouten meteen doorgeven i.p.v. 3x herhalen.
                if ($attempt === 2 || !$e->isDuplicateEntry()) {
                    throw $e;
                }
                $data['workorder_number'] = $this->generateWorkorderNumber();
            }
        }
        if (!$id) {
            throw new \RuntimeException('Werkorder kon niet worden aangemaakt');
        }

        return $id;
    }


    private function generateWorkorderNumber(): string
    {
        $prefix = CompanySettings::workorderNumberPrefix();
        $lastWo = Database::fetchOne(
            "SELECT workorder_number FROM workorders WHERE workorder_number LIKE ? ORDER BY id DESC LIMIT 1",
            [$prefix . '%']
        );
        $nextNumber = 1;
        if ($lastWo && preg_match('/-(\d+)$/', $lastWo['workorder_number'], $matches)) {
            $nextNumber = ((int) $matches[1]) + 1;
        }
        return $prefix . str_pad((string) $nextNumber, 4, '0', STR_PAD_LEFT);
    }

    public function getByStatus(string $status): array
    {
        return $this->repository->scopeStatus($status);
    }

    public function getByCustomer(int $customerId): array
    {
        return $this->repository->scopeCustomer($customerId);
    }

    public function getPlannedBetween(?string $fromDate, ?string $toDate, int $limit = 200): array
    {
        return $this->repository->scopeDateRange('planned_date', $fromDate, $toDate, $limit, 'planned_date', 'ASC');
    }

    public function listWithRelations(int $page, int $perPage, array $filters = [], bool $all = false): array
    {
        [$whereSql, $params] = $this->buildWhere($filters);

        $countSql = "SELECT COUNT(*) AS total
                     FROM workorders w
                     LEFT JOIN customers c ON c.id = w.customer_id
                     LEFT JOIN vehicles v ON v.id = w.vehicle_id
                     {$whereSql}";
        $count = Database::fetchOne($countSql, $params);
        $total = (int) ($count['total'] ?? 0);

        if ($all) {
            // ?all=1 is gecapt op 1000 rijen, geen ongelimiteerde dump
            $limitSql = ' LIMIT 1000';
        } else {
            $offset = ($page - 1) * $perPage;
            $limitSql = " LIMIT {$perPage} OFFSET {$offset}";
        }

        $sql = "SELECT
                    w.*,
                    c.name AS customer_name_join,
                    c.email AS customer_email,
                    c.phone AS customer_phone,
                    v.license_plate,
                    v.vin AS vehicle_vin,
                    v.make AS vehicle_make,
                    v.model AS vehicle_model
                FROM workorders w
                LEFT JOIN customers c ON c.id = w.customer_id
                LEFT JOIN vehicles v ON v.id = w.vehicle_id
                {$whereSql}
                ORDER BY w.id DESC{$limitSql}";

        $items = Database::fetchAll($sql, $params);
        $items = array_map(fn(array $row): array => $this->hydrateRelations($row), $items);
        $items = $this->attachRegisterStatus($items);

        return [
            'items' => $items,
            'total' => $total,
            'page' => $page,
            'per_page' => $all ? max(min($total, 1000), 1) : $perPage,
            'pages' => $all ? 1 : ($total > 0 ? (int) ceil($total / $perPage) : 0),
            'truncated' => $all && $total > 1000,
        ];
    }

    public function findByIdWithRelations(int $id): ?array
    {
        $sql = "SELECT
                    w.*,
                    c.name AS customer_name_join,
                    c.email AS customer_email,
                    c.phone AS customer_phone,
                    v.license_plate,
                    v.vin AS vehicle_vin,
                    v.make AS vehicle_make,
                    v.model AS vehicle_model
                FROM workorders w
                LEFT JOIN customers c ON c.id = w.customer_id
                LEFT JOIN vehicles v ON v.id = w.vehicle_id
                WHERE w.id = ?
                LIMIT 1";

        $item = Database::fetchOne($sql, [$id]);
        if (!$item) {
            return null;
        }

        return $this->attachRegisterStatus([$this->hydrateRelations($item)])[0];
    }

    /**
     * GP-082: register_status (bool) op de werkorder-response zodat
     * de afleverchecklist in de UI het registerboek-punt echt kan
     * tonen i.p.v. "onbekend". Match op kenteken of VIN, zelfde
     * logica als closureChecklist(). Eén batch-query met parameters
     * (geen kolom-kolom-vergelijking: garage_register en vehicles
     * hebben verschillende collaties, zie migratie v43).
     *
     * @param array<int, array<string, mixed>> $items
     * @return array<int, array<string, mixed>>
     */
    private function attachRegisterStatus(array $items): array
    {
        $plates = [];
        $vins = [];
        foreach ($items as $row) {
            $plate = trim((string) ($row['license_plate'] ?? ''));
            $vin = trim((string) ($row['vehicle_vin'] ?? ''));
            if ($plate !== '') {
                $plates[$plate] = true;
            }
            if ($vin !== '') {
                $vins[$vin] = true;
            }
        }
        $foundPlates = [];
        $foundVins = [];
        if ($plates !== [] || $vins !== []) {
            $conditions = [];
            $params = [];
            if ($plates !== []) {
                $conditions[] = 'license_plate IN ('
                    . implode(',', array_fill(0, count($plates), '?')) . ')';
                $params = array_merge($params, array_keys($plates));
            }
            if ($vins !== []) {
                $conditions[] = 'chassis_number IN ('
                    . implode(',', array_fill(0, count($vins), '?')) . ')';
                $params = array_merge($params, array_keys($vins));
            }
            $rows = Database::fetchAll(
                'SELECT license_plate, chassis_number FROM garage_register WHERE '
                . implode(' OR ', $conditions),
                $params
            );
            foreach ($rows as $row) {
                $foundPlates[trim((string) ($row['license_plate'] ?? ''))] = true;
                $foundVins[trim((string) ($row['chassis_number'] ?? ''))] = true;
            }
            unset($foundPlates[''], $foundVins['']);
        }
        foreach ($items as $i => $row) {
            $plate = trim((string) ($row['license_plate'] ?? ''));
            $vin = trim((string) ($row['vehicle_vin'] ?? ''));
            $items[$i]['register_status'] = ($plate !== '' && isset($foundPlates[$plate]))
                || ($vin !== '' && isset($foundVins[$vin]));
            unset($items[$i]['vehicle_vin']);
        }
        return $items;
    }

    private function buildWhere(array $filters): array
    {
        $allowedFilters = ['status', 'priority', 'customer_id', 'vehicle_id', 'assigned_to'];
        $where = [];
        $params = [];

        foreach ($filters as $col => $value) {
            if ($col === 'search') {
                $needle = '%' . $value . '%';
                $where[] = '(w.workorder_number LIKE ? OR w.description LIKE ? OR w.customer_name LIKE ? OR w.vehicle_info LIKE ? OR c.name LIKE ? OR v.license_plate LIKE ?)';
                $params[] = $needle;
                $params[] = $needle;
                $params[] = $needle;
                $params[] = $needle;
                $params[] = $needle;
                $params[] = $needle;
                continue;
            }

            if (!in_array($col, $allowedFilters, true)) {
                continue;
            }

            $where[] = "w.{$col} = ?";
            $params[] = $value;
        }

        $whereSql = empty($where) ? '' : ' WHERE ' . implode(' AND ', $where);
        return [$whereSql, $params];
    }

    private function hydrateRelations(array $row): array
    {
        $name = trim((string) ($row['customer_name'] ?? ''));
        if ($name === '') {
            $row['customer_name'] = (string) ($row['customer_name_join'] ?? '');
        }

        $vehicleInfo = trim((string) ($row['vehicle_info'] ?? ''));
        if ($vehicleInfo === '') {
            $parts = array_filter([
                trim((string) ($row['vehicle_make'] ?? '')),
                trim((string) ($row['vehicle_model'] ?? '')),
                trim((string) ($row['license_plate'] ?? '')),
            ], fn(string $part): bool => $part !== '');
            $row['vehicle_info'] = implode(' ', $parts);
        }

        return $row;
    }

    /**
     * @return array{id: int, message: string, status?: string,
     *               notification?: array<string, mixed>|null}
     */
    public function update(int $id, array $data, array $user): array
    {
        $validator = new WorkorderValidator(false);
        if (!$validator->validate($data)) {
            throw new ValidationException('Validatie mislukt');
        }

        $existing = $this->repository->findById($id);
        if (!$existing) {
            throw new ResourceNotFoundException('Werkorder niet gevonden');
        }

        // Hernoemen kan niet; completed_date is server-side.
        unset($data['workorder_number'], $data['completed_date']);
        // GP-080: kop-correctie (klant/voertuig/monteur/km/
        // omschrijving) kan zolang er niet gefactureerd is. Na
        // INVOICED/CANCELLED/DELIVERED ligt de kop vast — de
        // factuur verwijst ernaar — alleen notities mogen nog.
        // Ongewijzigde velden meesturen is geen wijziging.
        $existingStatus = (string) ($existing['status'] ?? '');
        if (in_array($existingStatus, ['INVOICED', 'CANCELLED', 'DELIVERED'], true)) {
            $blocked = [];
            foreach ($data as $field => $value) {
                if (
                    in_array(
                        $field,
                        ['notes', 'status', 'status_change_reason', 'acknowledge_open_items'],
                        true
                    )
                ) {
                    continue;
                }
                if ($field === 'km_out' && ($data['status'] ?? '') === 'DELIVERED') {
                    continue;
                }
                if ((string) ($value ?? '') !== (string) ($existing[$field] ?? '')) {
                    $blocked[] = $field;
                }
            }
            if ($blocked !== []) {
                throw new ValidationException(
                    "Werkorderkop kan niet meer gewijzigd worden bij status {$existingStatus}"
                    . ' (velden: ' . implode(', ', $blocked) . '); alleen notities mogen nog'
                );
            }
        }
        // Klant wisselen alleen zolang het werkorder nog niet gestart is
        // en er geen facturen aan hangen.
        if (
            isset($data['customer_id'])
            && (int) $data['customer_id'] !== (int) ($existing['customer_id'] ?? 0)
        ) {
            $invoiceCount = Database::fetchOne(
                'SELECT COUNT(*) AS c FROM invoices WHERE workorder_id = ?',
                [$id]
            );
            if (($existing['status'] ?? '') !== 'OPEN' || (int) ($invoiceCount['c'] ?? 0) > 0) {
                throw new ValidationException(
                    'Klant kan alleen gewijzigd worden op een nog niet gestart werkorder zonder facturen'
                );
            }
        }
        $mergedCustomer = (int) ($data['customer_id'] ?? $existing['customer_id'] ?? 0);
        $mergedVehicle = (int) ($data['vehicle_id'] ?? $existing['vehicle_id'] ?? 0);
        if ($mergedVehicle > 0 && $mergedCustomer > 0) {
            $veh = Database::fetchOne('SELECT customer_id FROM vehicles WHERE id = ?', [$mergedVehicle]);
            if ($veh && !empty($veh['customer_id']) && (int) $veh['customer_id'] !== $mergedCustomer) {
                throw new ValidationException('Voertuig hoort niet bij deze klant');
            }
        }

        // GP-082 compat: PUT {status: 'DELIVERED', km_out} is het
        // bevestigde afleverpad (de UI toont de checklist +
        // confirm met openstaande punten); het deliver-endpoint
        // blijft het checklist-gated pad. Beide eindigen in
        // deliver() met delivered_at + historie.
        if (($data['status'] ?? '') === 'DELIVERED') {
            $kmOut = isset($data['km_out']) && is_numeric($data['km_out'])
                ? (int) $data['km_out'] : null;
            $acknowledge = array_key_exists('acknowledge_open_items', $data)
                ? (bool) $data['acknowledge_open_items'] : true;
            $rest = $data;
            unset(
                $rest['status'],
                $rest['status_change_reason'],
                $rest['km_out'],
                $rest['acknowledge_open_items']
            );
            // Alleen echt gewijzigde restvelden eerst toepassen.
            $changed = [];
            foreach ($rest as $field => $value) {
                if ((string) ($value ?? '') !== (string) ($existing[$field] ?? '')) {
                    $changed[$field] = $value;
                }
            }
            if ($changed !== []) {
                $this->repository->updateRecord($id, $changed);
            }
            $delivered = $this->deliver($id, $kmOut, $acknowledge, $user);
            return [
                'id' => $id,
                'message' => 'Voertuig afgeleverd, dossier afgesloten',
                'status' => $delivered['status'],
                'already_delivered' => $delivered['already_delivered'],
                'checklist' => $delivered['checklist'],
            ];
        }
        unset($data['acknowledge_open_items']);

        $oldStatus = $existing['status'] ?? null;
        $newStatus = $data['status'] ?? null;
        $statusChanged = $newStatus && $oldStatus && $newStatus !== $oldStatus;

        $reason = null;
        if ($statusChanged) {
            $reason = $data['status_change_reason'] ?? null;
            unset($data['status'], $data['status_change_reason']);
        }

        if ($statusChanged) {
            $validation = $this->statusService->validateTransition((string)$oldStatus, (string)$newStatus);
            if (!$validation['valid']) {
                throw new ValidationException($validation['message']);
            }
        }

        Database::beginTransaction();
        try {
            if (!empty($data)) {
                $this->repository->updateRecord($id, $data);
            }
            $notificationResult = null;
            if ($statusChanged) {
                $result = $this->statusService->change($id, (string) $newStatus, $user, $reason);
                $notificationResult = $result['notification'] ?? null;
            }
            Database::commit();
        } catch (\Throwable $e) {
            Database::rollback();
            throw $e;
        }

        $response = [
            'id' => $id,
            'message' => 'Werkorder bijgewerkt',
        ];

        if ($notificationResult !== null) {
            $response['notification'] = $notificationResult;
        }

        return $response;
    }

    /**
     * GP-082: afsluitchecklist voor dossier-afsluiting/aflevering.
     * Toont vóór het afleveren welke wettelijke/praktische stappen
     * nog openstaan: werk afgerond, factuur aangemaakt + betaald,
     * km-uit vastgelegd, Car-Pass verwerkt, registerboek-entry,
     * geen revisie die op klantgoedkeuring wacht.
     *
     * @return array{workorder_id: int, status: string,
     *               delivered_at: ?string, km_out: ?int,
     *               items: array<int, array{key: string, label: string,
     *               ok: bool, detail: string}>,
     *               open_items: string[], all_ok: bool,
     *               ready_to_deliver: bool}
     */
    public function closureChecklist(int $id): array
    {
        $wo = Database::fetchOne(
            'SELECT w.*, v.license_plate, v.vin
             FROM workorders w LEFT JOIN vehicles v ON v.id = w.vehicle_id
             WHERE w.id = ?',
            [$id]
        );
        if (!$wo) {
            throw new ResourceNotFoundException('Werkorder niet gevonden');
        }
        $status = (string) ($wo['status'] ?? '');
        $invoice = Database::fetchOne(
            "SELECT id, invoice_number, payment_status FROM invoices
             WHERE workorder_id = ?
               AND COALESCE(type, 'factuur') = 'factuur'
               AND COALESCE(payment_status, 'concept') <> 'geannuleerd'
               AND deleted_at IS NULL
             ORDER BY id DESC LIMIT 1",
            [$id]
        );
        $carpass = Database::fetchOne(
            'SELECT status FROM carpass_observations
             WHERE workorder_id = ? ORDER BY id DESC LIMIT 1',
            [$id]
        );
        $carpassStatus = (string) ($carpass['status'] ?? '');
        $plate = trim((string) ($wo['license_plate'] ?? ''));
        $vin = trim((string) ($wo['vin'] ?? ''));
        $register = null;
        if ($plate !== '' || $vin !== '') {
            $conditions = [];
            $params = [];
            if ($plate !== '') {
                $conditions[] = 'license_plate = ?';
                $params[] = $plate;
            }
            if ($vin !== '') {
                $conditions[] = 'chassis_number = ?';
                $params[] = $vin;
            }
            $register = Database::fetchOne(
                'SELECT id FROM garage_register WHERE '
                . implode(' OR ', $conditions)
                . ' ORDER BY id DESC LIMIT 1',
                $params
            );
        }
        $pending = Database::fetchOne(
            "SELECT COUNT(*) AS c FROM workorder_revisions
             WHERE workorder_id = ? AND status = 'pending'",
            [$id]
        );
        $kmOut = !empty($wo['km_out']) ? (int) $wo['km_out'] : null;
        $items = [
            [
                'key' => 'work_completed',
                'label' => 'Werk afgerond',
                'ok' => in_array($status, ['COMPLETED', 'INVOICED', 'DELIVERED'], true),
                'detail' => 'Status: ' . $status,
            ],
            [
                'key' => 'invoice_created',
                'label' => 'Factuur aangemaakt',
                'ok' => $invoice !== null,
                'detail' => $invoice !== null
                    ? 'Factuur ' . (string) $invoice['invoice_number']
                    : 'Nog geen factuur voor dit werkorder',
            ],
            [
                'key' => 'invoice_paid',
                'label' => 'Factuur betaald',
                'ok' => ($invoice['payment_status'] ?? '') === 'betaald',
                'detail' => $invoice !== null
                    ? 'Betaalstatus: ' . (string) $invoice['payment_status']
                    : 'Geen factuur',
            ],
            [
                'key' => 'km_out_recorded',
                'label' => 'Kilometerstand bij aflevering vastgelegd',
                'ok' => $kmOut !== null && $kmOut > 0,
                'detail' => $kmOut !== null ? (string) $kmOut . ' km' : 'km-uit ontbreekt',
            ],
            [
                'key' => 'carpass_processed',
                'label' => 'Car-Pass verwerkt',
                'ok' => in_array(
                    $carpassStatus,
                    ['processed', 'confirmed', 'corrected'],
                    true
                ),
                'detail' => $carpassStatus !== ''
                    ? 'Car-Pass status: ' . $carpassStatus
                    : 'Geen Car-Pass-observatie voor dit werkorder',
            ],
            [
                'key' => 'register_entry',
                'label' => 'Registerboek-entry aanwezig',
                'ok' => $register !== null,
                'detail' => $register !== null
                    ? 'Register-entry #' . (string) $register['id']
                    : 'Geen register-entry voor dit voertuig',
            ],
            [
                'key' => 'no_pending_revisions',
                'label' => 'Geen revisie die op goedkeuring wacht',
                'ok' => (int) ($pending['c'] ?? 0) === 0,
                'detail' => (int) ($pending['c'] ?? 0) . ' openstaande revisie(s)',
            ],
        ];
        $open = array_values(array_map(
            static fn(array $item): string => $item['key'],
            array_filter($items, static fn(array $item): bool => !$item['ok'])
        ));
        return [
            'workorder_id' => $id,
            'status' => $status,
            'delivered_at' => $wo['delivered_at'] ?? null,
            'km_out' => $kmOut,
            'items' => $items,
            'open_items' => $open,
            'all_ok' => $open === [],
            'ready_to_deliver' => in_array($status, ['COMPLETED', 'INVOICED'], true),
        ];
    }

    /**
     * GP-082: lever het voertuig af en sluit het dossier
     * (status DELIVERED + delivered_at + km-uit + historie).
     * Alleen vanuit COMPLETED/INVOICED. Openstaande
     * checklist-punten blokkeren tenzij de gebruiker ze expliciet
     * bevestigt (acknowledge_open_items) — dat wordt in de
     * statushistorie vastgelegd. Idempotent bij herhaling.
     *
     * @param array<string, mixed> $user
     * @return array{id: int, status: string, already_delivered: bool,
     *               checklist: array<string, mixed>}
     */
    public function deliver(
        int $id,
        ?int $kmOut,
        bool $acknowledgeOpenItems,
        array $user
    ): array {
        $wo = $this->repository->findById($id);
        if (!$wo) {
            throw new ResourceNotFoundException('Werkorder niet gevonden');
        }
        $status = (string) ($wo['status'] ?? '');
        if ($status === 'DELIVERED') {
            return [
                'id' => $id,
                'status' => 'DELIVERED',
                'already_delivered' => true,
                'checklist' => $this->closureChecklist($id),
            ];
        }
        if (!in_array($status, ['COMPLETED', 'INVOICED'], true)) {
            throw new ValidationException(
                'Alleen een afgerond of gefactureerd werkorder kan afgeleverd worden; '
                . 'huidige status: ' . $status
            );
        }
        if ($kmOut !== null) {
            if ($kmOut < 0 || $kmOut > 9999999) {
                throw new ValidationException('km_out is ongeldig');
            }
            $kmIn = !empty($wo['km_in']) ? (int) $wo['km_in'] : null;
            if ($kmIn !== null && $kmOut > 0 && $kmOut < $kmIn) {
                throw new ValidationException(
                    'Kilometerstand bij aflevering mag niet kleiner zijn dan bij inname'
                );
            }
        }
        $checklist = $this->closureChecklist($id);
        $open = $checklist['open_items'];
        if ($kmOut !== null && $kmOut > 0) {
            // km-uit wordt met deze aflevering vastgelegd.
            $open = array_values(array_diff($open, ['km_out_recorded']));
        }
        if ($open !== [] && !$acknowledgeOpenItems) {
            throw new ValidationException(
                'Er staan nog punten open bij aflevering: ' . implode(', ', $open)
                . '. Bevestig expliciet om toch af te leveren.'
            );
        }
        $reason = 'Afgeleverd aan klant';
        if ($open !== []) {
            $reason .= '; openstaande punten bevestigd: ' . implode(', ', $open);
        }
        Database::beginTransaction();
        try {
            $stmt = Database::execute(
                "UPDATE workorders
                 SET status = 'DELIVERED', delivered_at = ?, km_out = ?, updated_at = ?
                 WHERE id = ? AND status IN ('COMPLETED', 'INVOICED')",
                [
                    date('Y-m-d H:i:s'),
                    $kmOut ?? $wo['km_out'] ?? null,
                    date('Y-m-d H:i:s'),
                    $id,
                ]
            );
            if ($stmt->rowCount() === 0) {
                throw new ValidationException(
                    'Werkorder is intussen gewijzigd; vernieuw en probeer opnieuw'
                );
            }
            Database::execute(
                'INSERT INTO workorder_status_history
                    (workorder_id, from_status, to_status, transition_type,
                     reason, changed_by, changed_by_name, changed_by_role)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
                [
                    $id,
                    $status,
                    'DELIVERED',
                    'forward',
                    $reason,
                    $user['user_id'] ?? null,
                    $user['name'] ?? 'System',
                    $user['role'] ?? null,
                ]
            );
            Database::commit();
        } catch (\Throwable $e) {
            Database::rollback();
            throw $e;
        }
        return [
            'id' => $id,
            'status' => 'DELIVERED',
            'already_delivered' => false,
            'checklist' => $this->closureChecklist($id),
        ];
    }
}
