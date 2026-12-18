<?php

declare(strict_types=1);

namespace GaragePro\Validators;

class InvoiceLineValidator extends BaseValidator
{
    private const VALID_VAT = [0, 6, 12, 21];

    protected function validateData(array $data): void
    {
        $this->required($data, 'invoice_id');
        $this->required($data, 'description');

        $this->integer($data, 'invoice_id');
        $this->minValue($data, 'invoice_id', 1);

        $this->maxLength($data, 'description', 500);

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
    }

    public function validateUpdate(array $data): bool
    {
        $this->errors = [];

        if (isset($data['invoice_id'])) {
            $this->integer($data, 'invoice_id');
            $this->minValue($data, 'invoice_id', 1);
        }

        if (isset($data['description'])) {
            $this->maxLength($data, 'description', 500);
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

        return empty($this->errors);
    }
}
