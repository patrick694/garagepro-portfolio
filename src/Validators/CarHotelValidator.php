<?php

declare(strict_types=1);

namespace GaragePro\Validators;

class CarHotelValidator extends BaseValidator
{
    private const TYPES = ['binnen', 'buiten', 'overdekt'];
    private const STATUSES = ['vrij', 'bezet', 'gereserveerd'];

    protected function validateData(array $data): void
    {
        $this->required($data, 'number');
        $this->maxLength($data, 'number', 10);

        if (isset($data['type'])) {
            $this->inArray($data, 'type', self::TYPES);
        }

        if (isset($data['status'])) {
            $this->inArray($data, 'status', self::STATUSES);
        }

        if (isset($data['price'])) {
            $this->numeric($data, 'price');
            $this->minValue($data, 'price', 0);
        }

        $this->maxLength($data, 'customer_name', 200);
        $this->maxLength($data, 'vehicle_info', 200);

        if (isset($data['occupied_since'])) {
            $this->date($data, 'occupied_since');
        }
    }

    public function validateUpdate(array $data): bool
    {
        $this->errors = [];

        if (isset($data['number'])) {
            $this->maxLength($data, 'number', 10);
        }

        if (isset($data['type'])) {
            $this->inArray($data, 'type', self::TYPES);
        }

        if (isset($data['status'])) {
            $this->inArray($data, 'status', self::STATUSES);
        }

        if (isset($data['price'])) {
            $this->numeric($data, 'price');
            $this->minValue($data, 'price', 0);
        }

        $this->maxLength($data, 'customer_name', 200);
        $this->maxLength($data, 'vehicle_info', 200);

        if (isset($data['occupied_since'])) {
            $this->date($data, 'occupied_since');
        }

        return empty($this->errors);
    }
}
