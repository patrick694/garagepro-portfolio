<?php

declare(strict_types=1);

namespace GaragePro\Validators;

class ContractValidator extends BaseValidator
{
    private const TYPES = ['onderhoud', 'verhuur', 'stalling', 'fleet'];
    private const FREQUENCIES = ['maandelijks', 'driemaandelijks', 'jaarlijks'];
    private const STATUSES = ['actief', 'verlopen', 'opgezegd'];

    protected function validateData(array $data): void
    {
        $this->required($data, 'contract_number');
        $this->required($data, 'type');
        $this->required($data, 'start_date');
        $this->required($data, 'end_date');

        $this->maxLength($data, 'contract_number', 20);
        $this->inArray($data, 'type', self::TYPES);
        $this->date($data, 'start_date');
        $this->date($data, 'end_date');

        if (isset($data['customer_id'])) {
            $this->integer($data, 'customer_id');
            $this->minValue($data, 'customer_id', 1);
        }

        $this->maxLength($data, 'customer_name', 200);

        if (isset($data['amount'])) {
            $this->numeric($data, 'amount');
            $this->minValue($data, 'amount', 0);
        }

        if (isset($data['frequency'])) {
            $this->inArray($data, 'frequency', self::FREQUENCIES);
        }

        if (isset($data['status'])) {
            $this->inArray($data, 'status', self::STATUSES);
        }

        if (isset($data['auto_invoice'])) {
            $this->inArray($data, 'auto_invoice', [0, 1, '0', '1', true, false]);
        }

        if (isset($data['auto_renewal'])) {
            $this->inArray($data, 'auto_renewal', [0, 1, '0', '1', true, false]);
        }

        $this->maxLength($data, 'renewal_status', 50);

        // Validate end_date >= start_date
        if (is_string($data['start_date'] ?? null) && is_string($data['end_date'] ?? null)) {
            if ($data['end_date'] < $data['start_date']) {
                $this->addError('end_date', 'Einddatum moet na startdatum liggen');
            }
        }
    }

    public function validateUpdate(array $data): bool
    {
        $this->errors = [];

        if (isset($data['contract_number'])) {
            $this->maxLength($data, 'contract_number', 20);
        }

        if (isset($data['type'])) {
            $this->inArray($data, 'type', self::TYPES);
        }

        if (isset($data['start_date'])) {
            $this->date($data, 'start_date');
        }

        if (isset($data['end_date'])) {
            $this->date($data, 'end_date');
        }

        if (isset($data['customer_id'])) {
            $this->integer($data, 'customer_id');
            $this->minValue($data, 'customer_id', 1);
        }

        $this->maxLength($data, 'customer_name', 200);

        if (isset($data['amount'])) {
            $this->numeric($data, 'amount');
            $this->minValue($data, 'amount', 0);
        }

        if (isset($data['frequency'])) {
            $this->inArray($data, 'frequency', self::FREQUENCIES);
        }

        if (isset($data['status'])) {
            $this->inArray($data, 'status', self::STATUSES);
        }

        if (isset($data['auto_invoice'])) {
            $this->inArray($data, 'auto_invoice', [0, 1, '0', '1', true, false]);
        }

        if (isset($data['auto_renewal'])) {
            $this->inArray($data, 'auto_renewal', [0, 1, '0', '1', true, false]);
        }

        $this->maxLength($data, 'renewal_status', 50);

        if (is_string($data['start_date'] ?? null) && is_string($data['end_date'] ?? null)) {
            if ($data['end_date'] < $data['start_date']) {
                $this->addError('end_date', 'Einddatum moet na startdatum liggen');
            }
        }

        return empty($this->errors);
    }
}
