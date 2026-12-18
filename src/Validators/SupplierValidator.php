<?php

declare(strict_types=1);

namespace GaragePro\Validators;

/**
 * Supplier Validator — V2
 */
class SupplierValidator extends BaseValidator
{
    private const CATEGORIES = [
        'onderdelen', 'elektronica', 'banden', 'olie_vloeistoffen',
        'carrosserie', 'gereedschap', 'diensten', 'overig',
    ];

    private const STATUSES = ['actief', 'inactief', 'geblokkeerd'];
    private const TYPES = ['leverancier', 'fabrikant', 'beide'];

    protected function validateData(array $data): void
    {
        // Verplichte velden
        $this->required($data, 'name');
        $this->required($data, 'email');

        // Naam
        $this->minLength($data, 'name', 2);
        $this->maxLength($data, 'name', 255);

        // E-mail velden
        $this->email($data, 'email');
        if (!empty($data['email_invoicing'])) {
            $this->email($data, 'email_invoicing');
        }
        if (!empty($data['email_orders'])) {
            $this->email($data, 'email_orders');
        }

        // Categorie
        if (isset($data['category'])) {
            $this->inArray($data, 'category', self::CATEGORIES);
        }

        // Status
        if (isset($data['status'])) {
            $this->inArray($data, 'status', self::STATUSES);
        }

        if (isset($data['type'])) {
            $this->inArray($data, 'type', self::TYPES);
        }

        // Website
        if (!empty($data['website'])) {
            $this->url($data, 'website');
        }

        // BTW-nummer (Belgisch/Nederlands formaat)
        if (!empty($data['vat_number'])) {
            $this->maxLength($data, 'vat_number', 20);
        }

        // BTW-percentage
        if (isset($data['vat_percentage'])) {
            $this->numeric($data, 'vat_percentage');
            $this->minValue($data, 'vat_percentage', 0);
            $this->maxValue($data, 'vat_percentage', 100);
        }

        // IBAN
        if (!empty($data['iban'])) {
            $this->maxLength($data, 'iban', 34);
            // Basis IBAN formaat check
            if (!preg_match('/^[A-Z]{2}\d{2}[A-Z0-9]{4,30}$/', strtoupper(str_replace(' ', '', is_string($data['iban']) ? $data['iban'] : '')))) {
                $this->addError('iban', 'Ongeldig IBAN-formaat');
            }
        }

        // Betalingstermijn
        if (isset($data['payment_terms'])) {
            $this->integer($data, 'payment_terms');
            $this->minValue($data, 'payment_terms', 0);
            $this->maxValue($data, 'payment_terms', 365);
        }

        // Minimum bestelbedrag
        if (isset($data['minimum_order_amount'])) {
            $this->numeric($data, 'minimum_order_amount');
            $this->minValue($data, 'minimum_order_amount', 0);
        }

        // Gemiddelde levertijd
        if (isset($data['avg_delivery_days'])) {
            $this->numeric($data, 'avg_delivery_days');
            $this->minValue($data, 'avg_delivery_days', 0);
        }

        // Taal
        if (isset($data['language'])) {
            $this->inArray($data, 'language', ['Nederlands', 'Frans', 'Duits', 'Engels']);
        }
    }
}
