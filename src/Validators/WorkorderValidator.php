<?php

declare(strict_types=1);

namespace GaragePro\Validators;

use GaragePro\Core\Database;
use GaragePro\Services\StatusCache;

/**
 * WorkorderValidator
 *
 * Server-side validatie voor het aanmaken en bijwerken van werkbonnen.
 *
 * Gebruik:
 *   $v = new WorkorderValidator();
 *   if (!$v->validate($data)) {
 *       return $this->error('Validatie mislukt', 'VALIDATION_ERROR', $v->getErrors(), 422);
 *   }
 */
class WorkorderValidator extends BaseValidator
{
    private const VALID_PRIORITIES = ['LOW', 'MEDIUM', 'HIGH', 'URGENT', 'low', 'medium', 'normal', 'high', 'urgent'];

    /** Valideer of het veld verplicht is bij aanmaken (store). */
    private bool $isNew;

    public function __construct(bool $isNew = true)
    {
        $this->isNew = $isNew;
    }

    protected function validateData(array $data): void
    {
        // ── Verplichte velden bij aanmaken ────────────────────────────────
        if ($this->isNew) {
            $this->required($data, 'customer_id');
            $this->required($data, 'vehicle_id');
            $this->required($data, 'description');
        }

        // ── customer_id / vehicle_id ───────────────────────────────────────
        if (isset($data['customer_id'])) {
            $this->integer($data, 'customer_id');
            $this->minValue($data, 'customer_id', 1);
            if (is_int($data['customer_id']) || (is_string($data['customer_id']) && ctype_digit($data['customer_id']))) {
                $this->validateForeignKey('customers', (int)$data['customer_id'], 'customer_id');
            }
        }

        if (isset($data['vehicle_id'])) {
            $this->integer($data, 'vehicle_id');
            $this->minValue($data, 'vehicle_id', 1);
            if (is_int($data['vehicle_id']) || (is_string($data['vehicle_id']) && ctype_digit($data['vehicle_id']))) {
                $this->validateForeignKey('vehicles', (int)$data['vehicle_id'], 'vehicle_id');
            }
        }

        // ── Omschrijving ──────────────────────────────────────────────────
        if (isset($data['description'])) {
            $this->minLength($data, 'description', 3);
            $this->maxLength($data, 'description', 2000);
        }

        // ── Prioriteit ────────────────────────────────────────────────────
        if (isset($data['priority'])) {
            $this->inArray($data, 'priority', self::VALID_PRIORITIES);
        }

        // ── Status (alleen bij update + werkelijke status) ─────────────────
        // Statuswijzigingen via PUT worden ook gevalideerd in de controller
        // (validateStatusTransition). Hier controleren we alleen de vormgeving.
        if (isset($data['status'])) {
            $this->maxLength($data, 'status', 50);
            if (is_string($data['status'])) {
                $this->validateStatusExists($data['status']);
            }
        }

        // ── Uren en kosten ────────────────────────────────────────────────
        foreach (['estimated_hours', 'actual_hours'] as $field) {
            if (isset($data[$field])) {
                $this->float($data, $field);
                $this->minValue($data, $field, 0);
                $this->maxValue($data, $field, 9999.99);
            }
        }

        foreach (['estimated_cost', 'actual_cost'] as $field) {
            if (isset($data[$field])) {
                $this->float($data, $field);
                $this->minValue($data, $field, 0);
                $this->maxValue($data, $field, 999999.99);
            }
        }

        // ── Kilometerstanden ──────────────────────────────────────────────
        foreach (['km_in', 'km_out'] as $field) {
            if (isset($data[$field])) {
                $this->integer($data, $field);
                $this->minValue($data, $field, 0);
                $this->maxValue($data, $field, 9999999);
            }
        }

        // km_out mag niet kleiner zijn dan km_in
        if (
            isset($data['km_in']) && isset($data['km_out'])
            && is_numeric($data['km_in']) && is_numeric($data['km_out'])
        ) {
            if ((int)$data['km_out'] > 0 && (int)$data['km_out'] < (int)$data['km_in']) {
                $this->addError('km_out', 'Kilometerstand bij uitrij mag niet kleiner zijn dan bij inrij');
            }
        }

        // ── Datumvelden ───────────────────────────────────────────────────
        foreach (['start_date', 'planned_date', 'estimated_completion_date', 'actual_completion_date', 'completed_date'] as $field) {
            if (!empty($data[$field])) {
                $this->date($data, $field, 'Y-m-d');
            }
        }

        // ── Tekstvelden lengte ────────────────────────────────────────────
        if (isset($data['notes'])) {
            $this->maxLength($data, 'notes', 5000);
        }

        if (isset($data['customer_name'])) {
            $this->maxLength($data, 'customer_name', 200);
        }

        if (isset($data['vehicle_info'])) {
            $this->maxLength($data, 'vehicle_info', 200);
        }

        if (isset($data['monteur_name'])) {
            $this->maxLength($data, 'monteur_name', 100);
        }
    }

    // ── Hulp-validaties ───────────────────────────────────────────────────

    private function validateForeignKey(string $table, int $id, string $field): void
    {
        try {
            $db = Database::getInstance();
            $stmt = $db->prepare("SELECT COUNT(*) FROM {$table} WHERE id = ?");
            $stmt->execute([$id]);
            if ((int)$stmt->fetchColumn() === 0) {
                $this->addError($field, "Record met id {$id} bestaat niet in {$table}");
            }
        } catch (\Exception) {
            // Bij DB-fout: geen fout toevoegen — controller handelt DB-fouten af
        }
    }

    private function validateStatusExists(string $statusCode): void
    {
        try {
            $cache  = new StatusCache();
            $status = $cache->getByCode($statusCode);
            if ($status === null || !($status['is_active'] ?? false)) {
                $this->addError('status', "Onbekende of inactieve status: {$statusCode}");
            }
        } catch (\Exception) {
            // Zwijgend negeren bij DB-problemen
        }
    }

    public function validateUpdate(array $data): bool
    {
        $this->isNew = false;
        return $this->validate($data);
    }
}
