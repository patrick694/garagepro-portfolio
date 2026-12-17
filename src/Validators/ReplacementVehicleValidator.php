<?php

declare(strict_types=1);

namespace GaragePro\Validators;

class ReplacementVehicleValidator extends BaseValidator
{
    private const STATUSES = ['beschikbaar', 'verhuurd', 'onderhoud'];

    protected function validateData(array $data): void
    {
        $this->required($data, 'make');
        $this->required($data, 'model');
        $this->required($data, 'license_plate');

        $this->maxLength($data, 'make', 50);
        $this->maxLength($data, 'model', 50);
        $this->maxLength($data, 'license_plate', 15);

        $this->maxLength($data, 'fuel_type', 20);

        if (isset($data['mileage'])) {
            $this->integer($data, 'mileage');
            $this->minValue($data, 'mileage', 0);
        }

        if (isset($data['status'])) {
            $this->inArray($data, 'status', self::STATUSES);
        }

        if (isset($data['daily_rate'])) {
            $this->numeric($data, 'daily_rate');
            $this->minValue($data, 'daily_rate', 0);
        }

        $this->maxLength($data, 'color', 30);
        $this->maxLength($data, 'renter', 200);

        if (isset($data['rental_start'])) {
            $this->date($data, 'rental_start');
        }

        if (isset($data['rental_end'])) {
            $this->date($data, 'rental_end');
        }

        if (!empty($data['rental_start']) && !empty($data['rental_end'])) {
            if ($data['rental_end'] < $data['rental_start']) {
                $this->addError('rental_end', 'Einddatum moet na startdatum liggen');
            }
        }
    }

    public function validateUpdate(array $data): bool
    {
        $this->errors = [];

        if (isset($data['make'])) {
            $this->maxLength($data, 'make', 50);
        }

        if (isset($data['model'])) {
            $this->maxLength($data, 'model', 50);
        }

        if (isset($data['license_plate'])) {
            $this->maxLength($data, 'license_plate', 15);
        }

        $this->maxLength($data, 'fuel_type', 20);

        if (isset($data['mileage'])) {
            $this->integer($data, 'mileage');
            $this->minValue($data, 'mileage', 0);
        }

        if (isset($data['status'])) {
            $this->inArray($data, 'status', self::STATUSES);
        }

        if (isset($data['daily_rate'])) {
            $this->numeric($data, 'daily_rate');
            $this->minValue($data, 'daily_rate', 0);
        }

        $this->maxLength($data, 'color', 30);
        $this->maxLength($data, 'renter', 200);

        if (isset($data['rental_start'])) {
            $this->date($data, 'rental_start');
        }

        if (isset($data['rental_end'])) {
            $this->date($data, 'rental_end');
        }

        if (!empty($data['rental_start']) && !empty($data['rental_end'])) {
            if ($data['rental_end'] < $data['rental_start']) {
                $this->addError('rental_end', 'Einddatum moet na startdatum liggen');
            }
        }

        return empty($this->errors);
    }
}
