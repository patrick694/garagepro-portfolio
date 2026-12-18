<?php

declare(strict_types=1);

namespace GaragePro\Validators;

class CustomerValidator extends BaseValidator
{
    private const TYPES = ['particulier', 'zakelijk'];

    protected function validateData(array $data): void
    {
        $this->required($data, 'name');
        $this->minLength($data, 'name', 2);
        $this->maxLength($data, 'name', 255);

        if (isset($data['type'])) {
            $this->inArray($data, 'type', self::TYPES);
        }

        if (!empty($data['email'])) {
            $this->email($data, 'email');
        }

        if (!empty($data['phone'])) {
            $this->maxLength($data, 'phone', 20);
        }

        if (!empty($data['vat_number'])) {
            $this->maxLength($data, 'vat_number', 20);
            if (!preg_match('/^[A-Z]{2}[0-9A-Z\.\-]{2,18}$/', strtoupper(str_replace(' ', '', is_string($data['vat_number']) ? $data['vat_number'] : '')))) {
                $this->addError('vat_number', 'Ongeldig BTW-nummer formaat');
            }
        }

        $this->maxLength($data, 'first_name', 255);
        $this->maxLength($data, 'company_name', 255);
        $this->maxLength($data, 'address', 255);
        $this->maxLength($data, 'city', 100);
        $this->maxLength($data, 'postal_code', 20);
        $this->maxLength($data, 'country', 100);

        if (isset($data['gdpr_consent'])) {
            $this->inArray($data, 'gdpr_consent', [0, 1, '0', '1', true, false]);
        }
    }

    /**
     * Validate voor update (naam niet verplicht, maar als aanwezig dan niet leeg).
     */
    public function validateUpdate(array $data): bool
    {
        $this->errors = [];

        if (isset($data['name'])) {
            $this->minLength($data, 'name', 2);
            $this->maxLength($data, 'name', 255);
        }

        if (isset($data['type'])) {
            $this->inArray($data, 'type', self::TYPES);
        }

        if (!empty($data['email'])) {
            $this->email($data, 'email');
        }

        if (!empty($data['vat_number'])) {
            $this->maxLength($data, 'vat_number', 20);
            if (!preg_match('/^[A-Z]{2}[0-9A-Z\.\-]{2,18}$/', strtoupper(str_replace(' ', '', is_string($data['vat_number']) ? $data['vat_number'] : '')))) {
                $this->addError('vat_number', 'Ongeldig BTW-nummer formaat');
            }
        }

        $this->maxLength($data, 'first_name', 255);
        $this->maxLength($data, 'company_name', 255);
        $this->maxLength($data, 'address', 255);
        $this->maxLength($data, 'city', 100);
        $this->maxLength($data, 'postal_code', 20);
        $this->maxLength($data, 'country', 100);

        return empty($this->errors);
    }
}
