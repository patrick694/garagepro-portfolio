<?php

declare(strict_types=1);

namespace GaragePro\Validators;

class TimeEntryValidator extends BaseValidator
{
    private const STATUSES = ['actief', 'afgerond'];

    public function __construct(private bool $isNew = true)
    {
    }

    protected function validateData(array $data): void
    {
        if ($this->isNew) {
            $this->required($data, 'employee_id', 'Medewerker is verplicht');
            $this->required($data, 'date', 'Datum is verplicht');
        }

        if (isset($data['employee_id'])) {
            $this->integer($data, 'employee_id', 'employee_id moet een geheel getal zijn');
            $this->minValue($data, 'employee_id', 1, 'Ongeldig medewerker-ID');
        }

        if (isset($data['workorder_id'])) {
            $this->integer($data, 'workorder_id', 'workorder_id moet een geheel getal zijn');
            $this->minValue($data, 'workorder_id', 1, 'Ongeldig werkorder-ID');
        }

        if (!empty($data['date'])) {
            $this->date($data, 'date'); // formaat Y-m-d (default)
        }

        // start_time / end_time: HH:MM of HH:MM:SS
        foreach (['start_time', 'end_time'] as $field) {
            if (!empty($data[$field])) {
                if (!is_string($data[$field]) || !preg_match('/^([01]\d|2[0-3]):[0-5]\d(:[0-5]\d)?$/', $data[$field])) {
                    $this->addError($field, "{$field} moet een geldig tijdformaat zijn (HH:MM)");
                }
            }
        }

        // Logische volgorde: start_time < end_time
        if (is_string($data['start_time'] ?? null) && is_string($data['end_time'] ?? null)) {
            if ($data['start_time'] >= $data['end_time']) {
                $this->addError('end_time', 'Eindtijd moet na starttijd liggen');
            }
        }

        if (isset($data['break_minutes'])) {
            $this->integer($data, 'break_minutes', 'Pauze moet in minuten opgegeven worden');
            $this->minValue($data, 'break_minutes', 0, 'Pauze mag niet negatief zijn');
            $this->maxValue($data, 'break_minutes', 480, 'Pauze mag max. 8 uur (480 min.) zijn');
        }

        if (isset($data['total_hours'])) {
            $this->float($data, 'total_hours', 'Totale uren moet een getal zijn');
            $this->minValue($data, 'total_hours', 0, 'Totale uren mag niet negatief zijn');
            $this->maxValue($data, 'total_hours', 24, 'Totale uren mag max. 24 zijn');
        }

        if (!empty($data['description'])) {
            $this->maxLength($data, 'description', 1000, 'Beschrijving mag max. 1000 tekens bevatten');
        }

        if (isset($data['status'])) {
            $this->inArray(
                $data,
                'status',
                self::STATUSES,
                'Ongeldige status. Kies uit: ' . implode(', ', self::STATUSES)
            );
        }
    }

    public function validateUpdate(array $data): bool
    {
        $this->isNew = false;
        return $this->validate($data);
    }
}
