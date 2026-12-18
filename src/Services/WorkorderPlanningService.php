<?php

declare(strict_types=1);

namespace GaragePro\Services;

use GaragePro\Core\Service;
use GaragePro\Core\Database;
use GaragePro\Repositories\Implementations\MySQLWorkorderRepository;
use GaragePro\Exceptions\ValidationException;

class WorkorderPlanningService extends Service
{
    private MySQLWorkorderRepository $workorderRepo;

    private const WO_TO_PLANNING_STATUS = [
        'OPEN' => 'gepland',
        'IN_PROGRESS' => 'bezig',
        'WAITING_PARTS' => 'bezig',
        'WAITING_APPROVAL' => 'bezig',
        'COMPLETED' => 'afgerond',
        'INVOICED' => 'afgerond',
        'CANCELLED' => 'geannuleerd',
    ];

    private const PLANNING_TO_WO_STATUS = [
        'gepland' => 'OPEN',
        'bezig' => 'IN_PROGRESS',
        'afgerond' => 'COMPLETED',
        'geannuleerd' => 'CANCELLED',
    ];

    public function __construct()
    {
        parent::__construct();
        $this->workorderRepo = new MySQLWorkorderRepository();
    }

    public function createWorkorderWithPlanning(array $data, bool $createPlanning = true): array
    {
        try {
            Database::beginTransaction();
            $workorderId = $this->createWorkorder($data);
            $planningId = null;

            if ($createPlanning && !empty($data['assigned_to'])) {
                $planningData = $this->buildPlanningFromWorkorder($workorderId, $data);
                $planningId = $this->createPlanningItem($planningData);
                Database::execute("UPDATE workorders SET planning_item_id = ?, updated_at = ? WHERE id = ?", [$planningId, date('Y-m-d H:i:s'), $workorderId]);
            }

            Database::commit();
            $this->logInfo('Werkorder created', ['workorder_id' => $workorderId, 'planning_id' => $planningId]);
            return ['workorder_id' => $workorderId, 'planning_id' => $planningId];
        } catch (\Exception $e) {
            Database::rollback();
            $this->logError('Werkorder creation failed', ['error' => $e->getMessage()]);
            throw new ValidationException('Werkorder aanmaken mislukt: ' . $e->getMessage());
        }
    }

    public function createPlanningWithWorkorder(array $data, bool $createWorkorder = true): array
    {
        try {
            Database::beginTransaction();
            $planningId = $this->createPlanningItem($data);
            $workorderId = null;

            if ($createWorkorder && !empty($data['title'])) {
                $workorderData = $this->buildWorkorderFromPlanning($planningId, $data);
                $workorderId = $this->createWorkorder($workorderData);
                Database::execute("UPDATE planning_items SET workorder_id = ? WHERE id = ?", [$workorderId, $planningId]);
                Database::execute("UPDATE workorders SET planning_item_id = ?, updated_at = ? WHERE id = ?", [$planningId, date('Y-m-d H:i:s'), $workorderId]);
            }

            Database::commit();
            $this->logInfo('Planning created', ['planning_id' => $planningId, 'workorder_id' => $workorderId]);
            return ['planning_id' => $planningId, 'workorder_id' => $workorderId];
        } catch (\Exception $e) {
            Database::rollback();
            $this->logError('Planning creation failed', ['error' => $e->getMessage()]);
            throw new ValidationException('Planning aanmaken mislukt: ' . $e->getMessage());
        }
    }

    public function updateWorkorder(int $workorderId, array $data): bool
    {
        try {
            Database::beginTransaction();
            $existing = $this->workorderRepo->findById($workorderId);
            if (!$existing) {
                throw new ValidationException('Werkorder niet gevonden');
            }

            $data['updated_at'] = date('Y-m-d H:i:s');
            $this->workorderRepo->update($workorderId, $data);

            $planningId = $existing['planning_item_id'] ?? null;
            if ($planningId) {
                $planningUpdates = $this->extractPlanningSync($data, $existing);
                if (!empty($planningUpdates)) {
                    $this->updatePlanningItem($planningId, $planningUpdates);
                }
            }

            Database::commit();
            return true;
        } catch (\Exception $e) {
            Database::rollback();
            throw new ValidationException('Werkorder bijwerken mislukt: ' . $e->getMessage());
        }
    }

    public function updatePlanning(int $planningId, array $data): bool
    {
        try {
            Database::beginTransaction();
            $existing = Database::fetchOne("SELECT * FROM planning_items WHERE id = ?", [$planningId]);
            if (!$existing) {
                throw new ValidationException('Planning item niet gevonden');
            }

            $this->updatePlanningItem($planningId, $data);

            $workorderId = $existing['workorder_id'] ?? null;
            if ($workorderId) {
                $workorderUpdates = $this->extractWorkorderSync($data, $existing);
                if (!empty($workorderUpdates)) {
                    $workorderUpdates['updated_at'] = date('Y-m-d H:i:s');
                    $this->workorderRepo->update($workorderId, $workorderUpdates);
                }
            }

            Database::commit();
            return true;
        } catch (\Exception $e) {
            Database::rollback();
            throw new ValidationException('Planning bijwerken mislukt: ' . $e->getMessage());
        }
    }

    private function createWorkorder(array $data): int
    {
        $data['created_at'] = $data['created_at'] ?? date('Y-m-d H:i:s');
        $data['updated_at'] = date('Y-m-d H:i:s');
        if (empty($data['workorder_number'])) {
            $data['workorder_number'] = $this->generateWorkorderNumber();
        }
        $sql = sprintf("INSERT INTO workorders (%s) VALUES (%s)", implode(', ', array_keys($data)), implode(', ', array_fill(0, count($data), '?')));
        Database::execute($sql, array_values($data));
        return (int) Database::lastInsertId();
    }

    private function createPlanningItem(array $data): int
    {
        $data['created_at'] = $data['created_at'] ?? date('Y-m-d H:i:s');
        $sql = sprintf("INSERT INTO planning_items (%s) VALUES (%s)", implode(', ', array_keys($data)), implode(', ', array_fill(0, count($data), '?')));
        Database::execute($sql, array_values($data));
        return (int) Database::lastInsertId();
    }

    private function updatePlanningItem(int $id, array $data): bool
    {
        if (empty($data)) {
            return true;
        }
        $sets = [];
        $params = [];
        foreach ($data as $col => $val) {
            $sets[] = "{$col} = ?";
            $params[] = $val;
        }
        $params[] = $id;
        Database::execute(sprintf("UPDATE planning_items SET %s WHERE id = ?", implode(', ', $sets)), $params);
        return true;
    }

    private function buildPlanningFromWorkorder(int $workorderId, array $woData): array
    {
        $planning = [
            'workorder_id' => $workorderId,
            'employee_id' => $woData['assigned_to'] ?? null,
            'employee_name' => $woData['monteur_name'] ?? $this->getEmployeeName($woData['assigned_to'] ?? null),
            'title' => $this->buildPlanningTitle($woData),
            'description' => $woData['description'] ?? null,
            'status' => $this->mapWorkorderStatusToPlanning($woData['status'] ?? 'OPEN'),
            'color' => $woData['color'] ?? '#3498db',
        ];
        if (!empty($woData['planned_date'])) {
            $planning['date'] = date('Y-m-d', strtotime($woData['planned_date']));
            $planning['start_time'] = date('Y-m-d H:i:s', strtotime($woData['planned_date']));
            $planning['end_time'] = date('Y-m-d H:i:s', strtotime($woData['planned_date'] . ' +2 hours'));
        }
        return array_filter($planning, fn($v) => $v !== null);
    }

    private function buildWorkorderFromPlanning(int $planningId, array $planData): array
    {
        $workorder = [
            'planning_item_id' => $planningId,
            'workorder_number' => $this->generateWorkorderNumber(),
            'assigned_to' => $planData['employee_id'] ?? null,
            'description' => $planData['description'] ?? $planData['title'] ?? null,
            'status' => $this->mapPlanningStatusToWorkorder($planData['status'] ?? 'gepland'),
            'priority' => 'MEDIUM',
        ];
        if (!empty($planData['title'])) {
            $extracted = $this->extractCustomerVehicleFromTitle($planData['title']);
            $workorder = array_merge($workorder, $extracted);
        }
        return array_filter($workorder, fn($v) => $v !== null);
    }

    private function extractPlanningSync(array $woData, array $existing): array
    {
        $sync = [];
        if (isset($woData['assigned_to'])) {
            $sync['employee_id'] = $woData['assigned_to'];
        }
        if (isset($woData['status'])) {
            $sync['status'] = $this->mapWorkorderStatusToPlanning($woData['status']);
        }
        return $sync;
    }

    private function extractWorkorderSync(array $planData, array $existing): array
    {
        $sync = [];
        if (isset($planData['employee_id'])) {
            $sync['assigned_to'] = $planData['employee_id'];
        }
        if (isset($planData['status'])) {
            $sync['status'] = $this->mapPlanningStatusToWorkorder($planData['status']);
        }
        return $sync;
    }

    private function buildPlanningTitle(array $woData): string
    {
        $parts = [];
        if (!empty($woData['customer_name'])) {
            $parts[] = $woData['customer_name'];
        }
        if (!empty($woData['vehicle_info'])) {
            $parts[] = $woData['vehicle_info'];
        }
        return !empty($parts) ? implode(' - ', $parts) : 'Werkorder';
    }

    private function extractCustomerVehicleFromTitle(string $title): array
    {
        $result = [];
        if (preg_match('/\(([A-Z0-9\-]+)\)/', $title, $matches)) {
            $vehicle = Database::fetchOne("SELECT id, customer_id FROM vehicles WHERE license_plate = ?", [$matches[1]]);
            if ($vehicle) {
                $result['vehicle_id'] = $vehicle['id'];
                $result['customer_id'] = $vehicle['customer_id'];
            }
        }
        return $result;
    }

    private function generateWorkorderNumber(): string
    {
        $prefix = 'WO-' . date('Y') . '-';
        $lastWo = Database::fetchOne("SELECT workorder_number FROM workorders WHERE workorder_number LIKE ? ORDER BY id DESC LIMIT 1", [$prefix . '%']);
        $nextNumber = 1;
        if ($lastWo && preg_match('/-(\d+)$/', $lastWo['workorder_number'], $matches)) {
            $nextNumber = ((int) $matches[1]) + 1;
        }
        return $prefix . str_pad((string) $nextNumber, 4, '0', STR_PAD_LEFT);
    }

    private function getEmployeeName(?int $employeeId): ?string
    {
        if (!$employeeId) {
            return null;
        }
        $employee = Database::fetchOne("SELECT name FROM users WHERE id = ?", [$employeeId]);
        return $employee['name'] ?? null;
    }

    private function mapWorkorderStatusToPlanning(string $woStatus): string
    {
        return self::WO_TO_PLANNING_STATUS[$woStatus] ?? 'gepland';
    }

    private function mapPlanningStatusToWorkorder(string $planStatus): string
    {
        return self::PLANNING_TO_WO_STATUS[$planStatus] ?? 'OPEN';
    }
}
