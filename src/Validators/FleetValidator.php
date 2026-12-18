<?php

declare(strict_types=1);

namespace GaragePro\Validators;

use GaragePro\Utils\Vin;

class FleetValidator extends BaseValidator
{
    private const STATUSES = ['actief', 'onderhoud', 'inactief'];

    protected function validateData(array $data): void
    {
        $this->required($data, 'make');
        $this->required($data, 'model');
        $this->required($data, 'license_plate');

        $this->maxLength($data, 'make', 50);
        $this->maxLength($data, 'model', 50);
        $this->maxLength($data, 'license_plate', 15);

        if (isset($data['year'])) {
            $this->integer($data, 'year');
            $this->minValue($data, 'year', 1900);
            $this->maxValue($data, 'year', 2100);
        }

        $this->maxLength($data, 'fuel_type', 20);

        if (isset($data['mileage'])) {
            $this->integer($data, 'mileage');
            $this->minValue($data, 'mileage', 0);
        }

        if (isset($data['status'])) {
            $this->inArray($data, 'status', self::STATUSES);
        }

        $this->maxLength($data, 'customer_name', 200);

        if (isset($data['purchase_price'])) {
            $this->numeric($data, 'purchase_price');
            $this->minValue($data, 'purchase_price', 0);
        }

        // Aankoopregistratie (aankoopprijs ingevuld) vereist een
        // chassisnummer: zonder VIN is het voertuig niet identificeerbaar
        // voor registerboek, Car-Pass en latere verkoop.
        if (!empty($data['vin']) && ($vinError = Vin::errorMessage($data['vin'])) !== null) {
            $this->addError('vin', $vinError);
        } elseif (
            isset($data['purchase_price']) && is_numeric($data['purchase_price'])
            && (float) $data['purchase_price'] > 0 && Vin::normalize($data['vin'] ?? null) === null
        ) {
            $this->addError(
                'vin',
                'Chassisnummer (VIN) is verplicht bij een aankoopregistratie (aankoopprijs ingevuld)'
            );
        }

        foreach (['monthly_fuel', 'monthly_maintenance', 'monthly_insurance', 'monthly_depreciation'] as $field) {
            if (isset($data[$field])) {
                $this->numeric($data, $field);
                $this->minValue($data, $field, 0);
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

        if (isset($data['year'])) {
            $this->integer($data, 'year');
            $this->minValue($data, 'year', 1900);
            $this->maxValue($data, 'year', 2100);
        }

        $this->maxLength($data, 'fuel_type', 20);

        if (isset($data['mileage'])) {
            $this->integer($data, 'mileage');
            $this->minValue($data, 'mileage', 0);
        }

        if (isset($data['status'])) {
            $this->inArray($data, 'status', self::STATUSES);
        }

        $this->maxLength($data, 'customer_name', 200);

        if (isset($data['purchase_price'])) {
            $this->numeric($data, 'purchase_price');
            $this->minValue($data, 'purchase_price', 0);
        }

        if (!empty($data['vin']) && ($vinError = Vin::errorMessage($data['vin'])) !== null) {
            $this->addError('vin', $vinError);
        } elseif (
            isset($data['purchase_price']) && is_numeric($data['purchase_price'])
            && (float) $data['purchase_price'] > 0
            && array_key_exists('vin', $data) && Vin::normalize($data['vin']) === null
        ) {
            $this->addError(
                'vin',
                'Chassisnummer (VIN) is verplicht bij een aankoopregistratie (aankoopprijs ingevuld)'
            );
        }

        foreach (['monthly_fuel', 'monthly_maintenance', 'monthly_insurance', 'monthly_depreciation'] as $field) {
            if (isset($data[$field])) {
                $this->numeric($data, $field);
                $this->minValue($data, $field, 0);
            }
        }

        return empty($this->errors);
    }
}
