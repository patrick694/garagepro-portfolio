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
                    v.make AS vehicle_make,
                    v.model AS vehicle_model
                FROM workorders w
                LEFT JOIN customers c ON c.id = w.customer_id
                LEFT JOIN vehicles v ON v.id = w.vehicle_id
                {$whereSql}
                ORDER BY w.id DESC{$limitSql}";

        $items = Database::fetchAll($sql, $params);
        $items = array_map(fn(array $row): array => $this->hydrateRelations($row), $items);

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

        return $this->hydrateRelations($item);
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
     * @return array{id: int, message: string, notification?: array<string, mixed>|null}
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
                if (in_array($field, ['notes', 'status', 'status_change_reason'], true)) {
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
}
