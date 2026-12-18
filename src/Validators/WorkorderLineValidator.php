<?php

declare(strict_types=1);

namespace GaragePro\Validators;

class WorkorderLineValidator extends BaseValidator
{
    private const TYPES = ['arbeid', 'onderdeel', 'extern'];
    private const VALID_VAT = [0, 6, 12, 21];

    protected function validateData(array $data): void
    {
        $this->required($data, 'workorder_id');
        $this->required($data, 'description');

        $this->integer($data, 'workorder_id');
        $this->minValue($data, 'workorder_id', 1);

        $this->maxLength($data, 'description', 500);

        if (isset($data['type'])) {
            $this->inArray($data, 'type', self::TYPES);
        }

        if (isset($data['quantity'])) {
            $this->numeric($data, 'quantity');
            $this->minValue($data, 'quantity', 0.01);
        }

        if (isset($data['unit_price'])) {
            $this->numeric($data, 'unit_price');
        }

        if (isset($data['vat_percentage'])) {
            $this->numeric($data, 'vat_percentage');
            $this->inArray($data, 'vat_percentage', array_merge(self::VALID_VAT, array_map(fn($v) => (float) $v, self::VALID_VAT), array_map(fn($v) => (string) $v, self::VALID_VAT)));
        }

        if (isset($data['from_stock'])) {
            $this->inArray($data, 'from_stock', [0, 1, '0', '1', true, false]);
        }
    }

    public function validateUpdate(array $data): bool
    {
        $this->errors = [];

        if (isset($data['workorder_id'])) {
            $this->integer($data, 'workorder_id');
            $this->minValue($data, 'workorder_id', 1);
        }

        if (isset($data['description'])) {
            $this->maxLength($data, 'description', 500);
        }

        if (isset($data['type'])) {
            $this->inArray($data, 'type', self::TYPES);
        }

        if (isset($data['quantity'])) {
            $this->numeric($data, 'quantity');
            $this->minValue($data, 'quantity', 0.01);
        }

        if (isset($data['unit_price'])) {
            $this->numeric($data, 'unit_price');
        }

        if (isset($data['vat_percentage'])) {
            $this->numeric($data, 'vat_percentage');
            $this->inArray($data, 'vat_percentage', array_merge(self::VALID_VAT, array_map(fn($v) => (float) $v, self::VALID_VAT), array_map(fn($v) => (string) $v, self::VALID_VAT)));
        }

        if (isset($data['from_stock'])) {
            $this->inArray($data, 'from_stock', [0, 1, '0', '1', true, false]);
        }

        return empty($this->errors);
    }
}
