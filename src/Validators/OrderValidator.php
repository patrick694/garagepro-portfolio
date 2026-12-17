<?php

declare(strict_types=1);

namespace GaragePro\Validators;

/**
 * Order Validator — V2
 */
class OrderValidator extends BaseValidator
{
    private const STATUSES = [
        'CONCEPT', 'BESTELD', 'DEELS_GELEVERD', 'GELEVERD', 'AFGEHANDELD', 'GEANNULEERD',
    ];

    protected function validateData(array $data): void
    {
        // supplier_id is optioneel bij automatisch aanmaken vanuit werkorder (kan null zijn)
        if (isset($data['supplier_id']) && $data['supplier_id'] !== null) {
            $this->numeric($data, 'supplier_id');
        }

        // workorder_id is optioneel (bestelling kan los staan)
        if (isset($data['workorder_id'])) {
            $this->numeric($data, 'workorder_id');
        }

        // Status
        if (isset($data['status'])) {
            $this->inArray($data, 'status', self::STATUSES);
        }

        // BTW-percentage
        if (isset($data['vat_percentage'])) {
            $this->numeric($data, 'vat_percentage');
            $this->minValue($data, 'vat_percentage', 0);
            $this->maxValue($data, 'vat_percentage', 100);
        }

        // Items validatie
        if (isset($data['items'])) {
            if (!is_array($data['items'])) {
                $this->addError('items', 'Items moet een array zijn');
            } else {
                foreach ($data['items'] as $i => $item) {
                    if (empty($item['part_name']) && empty($item['description'])) {
                        $this->addError("items[{$i}]", 'Omschrijving is verplicht');
                    }
                    if (!isset($item['quantity']) || !is_numeric($item['quantity']) || $item['quantity'] <= 0) {
                        $this->addError("items[{$i}]", 'Aantal moet groter zijn dan 0');
                    }
                    if (!isset($item['unit_price']) || !is_numeric($item['unit_price'])) {
                        $this->addError("items[{$i}]", 'Eenheidsprijs is verplicht');
                    }
                }
            }
        }

        // Tracking nummer
        if (!empty($data['tracking_number'])) {
            $this->maxLength($data, 'tracking_number', 100);
        }
    }
}
