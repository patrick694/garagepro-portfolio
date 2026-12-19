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

    /**
     * Overlap-check + schrijven atomair per medewerker/dag:
     * zonder lock passeren twee gelijktijdige requests allebei de
     * overlap-check en boeken dubbel. GET_LOCK serialiseert ze;
     * de tweede ziet daarna de eerste rij en krijgt 422.
     */
    public function store(): \GaragePro\Core\Response
    {
        $data = $this->getRequest()->getJson();
        return $this->withPlanningLock(
            (int) ($data['employee_id'] ?? 0),
            (string) ($data['date'] ?? ''),
            fn(): \GaragePro\Core\Response => parent::store()
        );
    }

    public function update(): \GaragePro\Core\Response
    {
        $id = (int) $this->getRequest()->getParam('id');
        $existing = $this->getRepo()->findById($id);
        $data = $this->getRequest()->getJson();
        $merged = array_merge($existing ?? [], $data);
        return $this->withPlanningLock(
            (int) ($merged['employee_id'] ?? 0),
            (string) ($merged['date'] ?? ''),
            fn(): \GaragePro\Core\Response => parent::update()
        );
    }

    private function withPlanningLock(
        int $employeeId,
        string $date,
        callable $fn
    ): \GaragePro\Core\Response {
        if ($employeeId <= 0 || $date === '') {
            return $fn();
        }
        $lockName = 'planning_' . $employeeId . '_' . $date;
        $row = Database::fetchOne('SELECT GET_LOCK(?, 10) AS locked', [$lockName]);
        if ((int) ($row['locked'] ?? 0) !== 1) {
            return $this->error(
                'Planning is bezet; probeer opnieuw',
                'CONFLICT',
                [],
                409
            );
        }
        try {
            return $fn();
        } finally {
            Database::fetchOne('SELECT RELEASE_LOCK(?) AS released', [$lockName]);
        }
    }

    private function overlap(array $data, ?int $excludeId): bool
    {
        if (empty($data['employee_id']) || empty($data['date'])) {
            return false;
        }
        // Zonder tijden = hele dag bezet: overlapt met alles die dag.
        // Omgekeerd overlapt een bestaand item zonder tijden ook met
        // elk nieuw getimed item. Zo is de check niet meer te omzeilen
        // door de tijden weg te laten.
        if (empty($data['start_time']) || empty($data['end_time'])) {
            $row = Database::fetchOne(
                "SELECT id FROM planning_items WHERE employee_id = ? AND date = ?
                 AND status != 'geannuleerd' AND id != ? LIMIT 1",
                [(int) $data['employee_id'], $data['date'], $excludeId ?? 0]
            );
            return $row !== null;
        }
        $row = Database::fetchOne(
            "SELECT id FROM planning_items WHERE employee_id = ? AND date = ? AND status != 'geannuleerd'
             AND (start_time IS NULL OR end_time IS NULL OR (start_time < ? AND end_time > ?))
             AND id != ? LIMIT 1",
            [(int) $data['employee_id'], $data['date'], $data['end_time'], $data['start_time'], $excludeId ?? 0]
        );
        return $row !== null;
    }

    private function invalidTimeRange(array $data): bool
    {
        return !empty($data['start_time']) && !empty($data['end_time'])
            && (string) $data['end_time'] <= (string) $data['start_time'];
    }

    protected function beforeUpdate(int $id, array $data, array $existing): ?\GaragePro\Core\Response
    {
        $merged = array_merge($existing, $data);
        if ($this->invalidTimeRange($merged)) {
            return $this->error('Eindtijd moet na starttijd liggen', 'VALIDATION_ERROR', [], 422);
        }
        if ($this->overlap($merged, $id)) {
            return $this->error('Medewerker heeft al een planning in dit tijdvak', 'VALIDATION_ERROR', [], 422);
        }
        return null;
    }

    protected function beforeStoreGuard(array $data): ?\GaragePro\Core\Response
    {
        if ($this->invalidTimeRange($data)) {
            return $this->error('Eindtijd moet na starttijd liggen', 'VALIDATION_ERROR', [], 422);
        }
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
