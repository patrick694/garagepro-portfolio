<?php

declare(strict_types=1);

namespace GaragePro\Controllers;

use GaragePro\Core\Database;
use GaragePro\Validators\PlanningValidator;

class PlanningController extends ResourceController
{
    protected string $table = 'planning_items';
    protected ?string $validatorClass = PlanningValidator::class;
    protected string $entityName = 'Planning item';
    protected string $resourceName = 'planning';
    protected array $filterableColumns = ['employee_id', 'status', 'date'];
    protected array $searchColumns = ['title', 'description', 'employee_name'];
    protected array $allowedColumns = [
        'employee_id', 'employee_name', 'workorder_id', 'title', 'description',
        'date', 'start_time', 'end_time', 'color', 'status',
    ];

    private function overlap(array $data, ?int $excludeId): bool
    {
        if (empty($data['employee_id']) || empty($data['date']) || empty($data['start_time']) || empty($data['end_time'])) {
            return false;
        }
        $row = Database::fetchOne(
            "SELECT id FROM planning_items WHERE employee_id = ? AND date = ? AND status != 'geannuleerd'
             AND start_time < ? AND end_time > ? AND id != ? LIMIT 1",
            [(int) $data['employee_id'], $data['date'], $data['end_time'], $data['start_time'], $excludeId ?? 0]
        );
        return $row !== null;
    }

    protected function beforeUpdate(int $id, array $data, array $existing): ?\GaragePro\Core\Response
    {
        $merged = array_merge($existing, $data);
        if ($this->overlap($merged, $id)) {
            return $this->error('Medewerker heeft al een planning in dit tijdvak', 'VALIDATION_ERROR', [], 422);
        }
        return null;
    }

    protected function beforeStoreGuard(array $data): ?\GaragePro\Core\Response
    {
        return $this->overlap($data, null)
            ? $this->error('Medewerker heeft al een planning in dit tijdvak', 'VALIDATION_ERROR', [], 422)
            : null;
    }

    protected function beforeStore(array $data): array
    {
        if (!empty($data['employee_id']) && empty($data['employee_name'])) {
            $emp = Database::fetchOne(
                'SELECT first_name, name FROM employees WHERE id = ?',
                [(int) $data['employee_id']]
            );
            if ($emp) {
                $data['employee_name'] = trim(($emp['first_name'] ?? '') . ' ' . ($emp['name'] ?? ''));
            }
        }
        return $data;
    }
}
