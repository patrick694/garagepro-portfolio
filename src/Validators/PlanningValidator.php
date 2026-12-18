<?php

declare(strict_types=1);

namespace GaragePro\Validators;

class PlanningValidator extends BaseValidator
{
    private const STATUSES = ['gepland', 'bezig', 'afgerond', 'geannuleerd'];

    protected function validateData(array $data): void
    {
        $this->required($data, 'employee_id');
        $this->required($data, 'date');
        $this->required($data, 'title');

        $this->integer($data, 'employee_id');
        $this->minValue($data, 'employee_id', 1);

        $this->minLength($data, 'title', 2);
        $this->maxLength($data, 'title', 255);

        $this->date($data, 'date');

        if (!empty($data['start_time'])) {
            if (!is_string($data['start_time']) || !preg_match('/^([01]\d|2[0-3]):[0-5]\d(:[0-5]\d)?$/', $data['start_time'])) {
                $this->addError('start_time', 'Ongeldig tijdformaat (HH:MM verwacht)');
            }
        }

        if (!empty($data['end_time'])) {
            if (!is_string($data['end_time']) || !preg_match('/^([01]\d|2[0-3]):[0-5]\d(:[0-5]\d)?$/', $data['end_time'])) {
                $this->addError('end_time', 'Ongeldig tijdformaat (HH:MM verwacht)');
            }
        }

        if (
            is_string($data['start_time'] ?? null) && is_string($data['end_time'] ?? null)
            && $data['end_time'] <= $data['start_time']
        ) {
            $this->addError('end_time', 'Eindtijd moet na starttijd liggen');
        }
        if (isset($data['status'])) {
            $this->inArray($data, 'status', self::STATUSES);
        }

        if (isset($data['workorder_id'])) {
            $this->integer($data, 'workorder_id');
        }

        $this->maxLength($data, 'description', 5000);
        $this->maxLength($data, 'color', 20);
    }

    public function validateUpdate(array $data): bool
    {
        $this->errors = [];

        if (isset($data['employee_id'])) {
            $this->integer($data, 'employee_id');
            $this->minValue($data, 'employee_id', 1);
        }

        if (isset($data['title'])) {
            $this->minLength($data, 'title', 2);
            $this->maxLength($data, 'title', 255);
        }

        if (isset($data['date'])) {
            $this->date($data, 'date');
        }

        if (!empty($data['start_time'])) {
            if (!is_string($data['start_time']) || !preg_match('/^([01]\d|2[0-3]):[0-5]\d(:[0-5]\d)?$/', $data['start_time'])) {
                $this->addError('start_time', 'Ongeldig tijdformaat (HH:MM verwacht)');
            }
        }

        if (!empty($data['end_time'])) {
            if (!is_string($data['end_time']) || !preg_match('/^([01]\d|2[0-3]):[0-5]\d(:[0-5]\d)?$/', $data['end_time'])) {
                $this->addError('end_time', 'Ongeldig tijdformaat (HH:MM verwacht)');
            }
        }

        if (
            is_string($data['start_time'] ?? null) && is_string($data['end_time'] ?? null)
            && $data['end_time'] <= $data['start_time']
        ) {
            $this->addError('end_time', 'Eindtijd moet na starttijd liggen');
        }
        if (isset($data['status'])) {
            $this->inArray($data, 'status', self::STATUSES);
        }

        $this->maxLength($data, 'description', 5000);
        $this->maxLength($data, 'color', 20);

        return empty($this->errors);
    }
}
