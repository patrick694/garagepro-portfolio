<?php

declare(strict_types=1);

namespace GaragePro\Validators;

class CashbookValidator extends BaseValidator
{
    private const TYPES = ['in', 'uit'];

    protected function validateData(array $data): void
    {
        $this->required($data, 'date');
        $this->required($data, 'type');
        $this->required($data, 'amount');
        $this->required($data, 'description');

        $this->date($data, 'date');
        $this->inArray($data, 'type', self::TYPES);

        if (isset($data['amount'])) {
            $this->numeric($data, 'amount');
            $this->minValue($data, 'amount', 0.01);
        }

        $this->maxLength($data, 'description', 500);
        $this->maxLength($data, 'category', 100);
        $this->maxLength($data, 'reference', 100);
        $this->maxLength($data, 'payment_method', 50);
    }

    /**
     * Kasboekregels zijn immutable — update is geblokkeerd in controller.
     * validateUpdate() bestaat voor compleetheid.
     */
    public function validateUpdate(array $data): bool
    {
        $this->errors = [];
        $this->addError('_general', 'Kasboekregels mogen niet gewijzigd worden');
        return false;
    }
}
