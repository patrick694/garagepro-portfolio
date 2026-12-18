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
