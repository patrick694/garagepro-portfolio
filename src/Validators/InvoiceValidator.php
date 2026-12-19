<?php

declare(strict_types=1);

namespace GaragePro\Validators;

use GaragePro\Utils\Vin;

class InvoiceValidator extends BaseValidator
{
    private const TYPES = ['factuur', 'offerte', 'creditnota'];
    private const PAYMENT_STATUSES = ['concept', 'open', 'verstuurd', 'deels_betaald', 'betaald', 'vervallen', 'geannuleerd'];
    private const VAT_REGIMES = ['standaard', 'margeregeling', 'vrijgesteld', 'verlegging', 'intracommunautair'];

    protected function validateData(array $data): void
    {
        $this->required($data, 'customer_id');
        $this->integer($data, 'customer_id');
        $this->minValue($data, 'customer_id', 1);

        if (isset($data['type'])) {
            $this->inArray($data, 'type', self::TYPES);
        }

        if (isset($data['subtotal'])) {
            $this->numeric($data, 'subtotal');
        }

        if (isset($data['vat_amount'])) {
            $this->numeric($data, 'vat_amount');
            $this->minValue($data, 'vat_amount', 0);
        }

        if (isset($data['total'])) {
            $this->numeric($data, 'total');
            $this->minValue($data, 'total', 0);
        }
        if (isset($data['subtotal'])) {
            $this->minValue($data, 'subtotal', 0);
        }
        if (
            is_string($data['issue_date'] ?? null) && is_string($data['due_date'] ?? null)
            && $data['due_date'] < $data['issue_date']
        ) {
            $this->addError('due_date', 'Vervaldatum voor factuurdatum');
        }

        if (isset($data['payment_status'])) {
            $lower = is_string($data['payment_status']) ? strtolower(trim($data['payment_status'])) : '';
            // Allow mapped values too
            $allAllowed = array_merge(self::PAYMENT_STATUSES, ['niet_betaald', 'open', 'unpaid', 'paid', 'sent', 'overdue']);
            if (!in_array($lower, $allAllowed, true)) {
                $this->addError('payment_status', 'Ongeldige betalingsstatus');
            }
        }

        if (!empty($data['issue_date'])) {
            $this->date($data, 'issue_date');
        }

        if (!empty($data['due_date'])) {
            $this->date($data, 'due_date');
        }

        if (isset($data['workorder_id'])) {
            $this->integer($data, 'workorder_id');
        }


        if (isset($data['vat_regime'])) {
            $this->inArray($data, 'vat_regime', self::VAT_REGIMES);
        }
        if (!empty($data['service_date'])) {
            $this->date($data, 'service_date');
        }
        if (isset($data['original_invoice_id'])) {
            $this->integer($data, 'original_invoice_id');
            $this->minValue($data, 'original_invoice_id', 1);
        }
        $this->maxLength($data, 'customer_name', 255);
        $this->maxLength($data, 'notes', 5000);
        $this->maxLength($data, 'buyer_reference', 100);
        $this->maxLength($data, 'purchase_order_reference', 100);

        // Chassisnummer: formaat hard zodra ingevuld; verplicht bij
        // margeregeling (verkoop gebruikt voertuig/goed), anders is
        // de verkoop niet aan een voertuig te koppelen.
        if (!empty($data['vin']) && ($vinError = Vin::errorMessage($data['vin'])) !== null) {
            $this->addError('vin', $vinError);
        } elseif (
            ($data['vat_regime'] ?? null) === 'margeregeling'
            && Vin::normalize($data['vin'] ?? null) === null
        ) {
            $this->addError(
                'vin',
                'Chassisnummer (VIN) is verplicht bij margeregeling'
                . ' (verkoop gebruikt voertuig)'
            );
        }
    }

    public function validateUpdate(array $data): bool
    {
        $this->errors = [];

        if (isset($data['customer_id'])) {
            $this->integer($data, 'customer_id');
            $this->minValue($data, 'customer_id', 1);
        }

        if (isset($data['type'])) {
            $this->inArray($data, 'type', self::TYPES);
        }

        if (isset($data['subtotal'])) {
            $this->numeric($data, 'subtotal');
        }

        if (isset($data['vat_amount'])) {
            $this->numeric($data, 'vat_amount');
            $this->minValue($data, 'vat_amount', 0);
        }

        if (isset($data['total'])) {
            $this->numeric($data, 'total');
            $this->minValue($data, 'total', 0);
        }
        if (isset($data['subtotal'])) {
            $this->minValue($data, 'subtotal', 0);
        }
        if (
            is_string($data['issue_date'] ?? null) && is_string($data['due_date'] ?? null)
            && $data['due_date'] < $data['issue_date']
        ) {
            $this->addError('due_date', 'Vervaldatum voor factuurdatum');
        }

        if (!empty($data['issue_date'])) {
            $this->date($data, 'issue_date');
        }

        if (!empty($data['due_date'])) {
            $this->date($data, 'due_date');
        }

        if (isset($data['payment_status'])) {
            $this->inArray($data, 'payment_status', self::PAYMENT_STATUSES);
        }

        $this->maxLength($data, 'customer_name', 255);
        $this->maxLength($data, 'notes', 5000);
        $this->maxLength($data, 'buyer_reference', 100);
        $this->maxLength($data, 'purchase_order_reference', 100);

        // GP-067: validateUpdate valideerde vat_regime/service_date
        // niet, zodat een update een onzin-regime of datum kon zetten
        // die create wel weigerde.
        if (isset($data['vat_regime'])) {
            $this->inArray($data, 'vat_regime', self::VAT_REGIMES);
        }
        if (!empty($data['service_date'])) {
            $this->date($data, 'service_date');
        }
        if (isset($data['original_invoice_id'])) {
            $this->integer($data, 'original_invoice_id');
            $this->minValue($data, 'original_invoice_id', 1);
        }

        if (!empty($data['vin']) && ($vinError = Vin::errorMessage($data['vin'])) !== null) {
            $this->addError('vin', $vinError);
        } elseif (
            ($data['vat_regime'] ?? null) === 'margeregeling'
            && array_key_exists('vin', $data) && Vin::normalize($data['vin']) === null
        ) {
            $this->addError(
                'vin',
                'Chassisnummer (VIN) is verplicht bij margeregeling'
                . ' (verkoop gebruikt voertuig)'
            );
        }

        return empty($this->errors);
    }
}
