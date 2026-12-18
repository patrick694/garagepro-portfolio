<?php

declare(strict_types=1);

namespace GaragePro\Validators;

class StockValidator extends BaseValidator
{
    private const VAT_RATES = [0, 6, 12, 21];

    public function __construct(private bool $isNew = true)
    {
    }

    protected function validateData(array $data): void
    {
        if ($this->isNew) {
            $this->required($data, 'part_name', 'Artikelnaam is verplicht');
            $this->required($data, 'part_code', 'Artikelcode is verplicht');
        }

        if (!empty($data['part_name'])) {
            $this->minLength($data, 'part_name', 2, 'Artikelnaam moet minstens 2 tekens bevatten');
            $this->maxLength($data, 'part_name', 255, 'Artikelnaam mag max. 255 tekens bevatten');
        }

        if (!empty($data['part_code'])) {
            $this->maxLength($data, 'part_code', 100, 'Artikelcode mag max. 100 tekens bevatten');
        }

        if (!empty($data['part_number'])) {
            $this->maxLength($data, 'part_number', 100, 'Onderdeelnummer mag max. 100 tekens bevatten');
        }

        if (!empty($data['ean'])) {
            $ean = (is_string($data['ean']) || is_int($data['ean']))
                ? preg_replace('/\D/', '', (string) $data['ean'])
                : '';
            if (!in_array(strlen($ean), [8, 13], true)) {
                $this->addError('ean', 'EAN-code moet 8 of 13 cijfers bevatten');
            }
        }

        foreach (['unit_cost', 'purchase_price', 'sell_price'] as $field) {
            if (isset($data[$field])) {
                $this->float($data, $field, "Ongeldige waarde voor {$field}");
                $this->minValue($data, $field, 0, "{$field} mag niet negatief zijn");
                $this->maxValue($data, $field, 9999999.99, "{$field} is te hoog");
            }
        }

        if (isset($data['vat_percentage'])) {
            // Geen (int)-cast: "21abc" of true mag geen 21/1 worden.
            $vat = $data['vat_percentage'];
            $vatOk = (is_int($vat) || is_float($vat) || (is_string($vat) && is_numeric($vat)))
                && in_array((float) $vat, array_map('floatval', self::VAT_RATES), true);
            if (!$vatOk) {
                $this->addError(
                    'vat_percentage',
                    'Ongeldig BTW-tarief. Kies uit: ' . implode('%, ', self::VAT_RATES) . '%'
                );
            }
        }

        foreach (['quantity', 'quantity_in_stock', 'minimum_quantity', 'minimum_stock', 'reorder_quantity'] as $f) {
            if (isset($data[$f])) {
                $this->integer($data, $f, "Ongeldige waarde voor {$f}");
                $this->minValue($data, $f, 0, "{$f} mag niet negatief zijn");
            }
        }

        if (!empty($data['location'])) {
            $this->maxLength($data, 'location', 100, 'Locatie mag max. 100 tekens bevatten');
        }

        if (!empty($data['category'])) {
            $this->maxLength($data, 'category', 100, 'Categorie mag max. 100 tekens bevatten');
        }
    }

    public function validateUpdate(array $data): bool
    {
        $this->isNew = false;
        return $this->validate($data);
    }
}
