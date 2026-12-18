<?php

declare(strict_types=1);

namespace GaragePro\Validators;

/**
 * Order Item Validator
 */
class OrderItemValidator extends BaseValidator
{
    protected function validateData(array $data): void
    {
        $this->required($data, 'part_code');
        $this->required($data, 'quantity');
        $this->required($data, 'unit_price');

        $this->numeric($data, 'quantity');
        $this->numeric($data, 'unit_price');

        $this->minValue($data, 'quantity', 1);
        $this->minValue($data, 'unit_price', 0);
        $this->maxValue($data, 'quantity', 999999);
        $this->maxValue($data, 'unit_price', 999999.99);

        $this->maxLength($data, 'part_code', 100);
    }
}
