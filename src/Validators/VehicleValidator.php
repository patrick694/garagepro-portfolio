<?php

declare(strict_types=1);

namespace GaragePro\Validators;

use GaragePro\Utils\Vin;

class VehicleValidator extends BaseValidator
{
    private const FUEL_TYPES = ['benzine', 'diesel', 'elektrisch', 'hybride', 'lpg'];

    protected function validateData(array $data): void
    {
        $this->required($data, 'license_plate');
        $this->maxLength($data, 'license_plate', 20);

        // Chassisnummer: ISO 3779-formaat is hard (422), het
        // controlecijfer niet (EU-VINs, zie Utils\Vin).
        if (!empty($data['vin']) && ($vinError = Vin::errorMessage($data['vin'])) !== null) {
            $this->addError('vin', $vinError);
        }

        $this->maxLength($data, 'make', 100);
        $this->maxLength($data, 'model', 100);

        if (isset($data['year'])) {
            $this->integer($data, 'year');
            $this->minValue($data, 'year', 1900);
            $this->maxValue($data, 'year', (int)date('Y') + 2);
        }

        if (isset($data['fuel_type'])) {
            $this->inArray($data, 'fuel_type', self::FUEL_TYPES);
        }

        if (isset($data['mileage'])) {
            $this->integer($data, 'mileage');
            $this->minValue($data, 'mileage', 0);
        }

        if (isset($data['customer_id'])) {
            $this->integer($data, 'customer_id');
            $this->minValue($data, 'customer_id', 1);
        }

        $this->maxLength($data, 'color', 50);
    }

    public function validateUpdate(array $data): bool
    {
        $this->errors = [];

        if (isset($data['license_plate'])) {
            $this->maxLength($data, 'license_plate', 20);
        }

        // Chassisnummer: ISO 3779-formaat is hard (422), het
        // controlecijfer niet (EU-VINs, zie Utils\Vin).
        if (!empty($data['vin']) && ($vinError = Vin::errorMessage($data['vin'])) !== null) {
            $this->addError('vin', $vinError);
        }

        if (isset($data['year'])) {
            $this->integer($data, 'year');
            $this->minValue($data, 'year', 1900);
            $this->maxValue($data, 'year', (int)date('Y') + 2);
        }

        if (isset($data['fuel_type'])) {
            $this->inArray($data, 'fuel_type', self::FUEL_TYPES);
        }

        if (isset($data['mileage'])) {
            $this->integer($data, 'mileage');
            $this->minValue($data, 'mileage', 0);
        }

        $this->maxLength($data, 'make', 100);
        $this->maxLength($data, 'model', 100);
        $this->maxLength($data, 'color', 50);

        return empty($this->errors);
    }
}
