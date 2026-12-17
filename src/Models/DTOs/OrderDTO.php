<?php

declare(strict_types=1);

namespace GaragePro\Models\DTOs;

/**
 * Order Data Transfer Object — Uitgebreid V2
 */
class OrderDTO
{
    public function __construct(
        public ?int $id = null,
        public ?string $order_number = null,
        public ?int $supplier_id = null,
        public ?int $workorder_id = null,
        public ?string $supplier_reference = null,
        public ?float $subtotal = 0.00,
        public ?float $vat_amount = 0.00,
        public ?float $total_price = 0.00,
        public ?string $currency = 'EUR',
        public ?float $vat_percentage = 21.00,
        public ?string $status = 'CONCEPT',
        public ?string $expected_delivery = null,
        public ?string $actual_delivery_date = null,
        public ?string $ordered_at = null,
        public ?string $delivered_at = null,
        public ?string $tracking_number = null,
        public ?bool $hide_prices = false,
        public ?string $notes = null,
        public ?array $items = null,
        public ?int $created_by = null,
        public ?string $created_at = null,
        public ?string $updated_at = null,
    ) {
    }

    public function toArray(): array
    {
        $reflect = new \ReflectionClass($this);
        $properties = $reflect->getProperties();

        $array = [];
        foreach ($properties as $property) {
            $value = $this->{$property->getName()};
            if ($value !== null) {
                $array[$property->getName()] = $value;
            }
        }

        return $array;
    }

    public static function fromArray(array $data): self
    {
        return new self(
            id: $data['id'] ?? null,
            order_number: $data['order_number'] ?? null,
            supplier_id: isset($data['supplier_id']) ? (int)$data['supplier_id'] : null,
            workorder_id: isset($data['workorder_id']) ? (int)$data['workorder_id'] : null,
            supplier_reference: $data['supplier_reference'] ?? null,
            subtotal: isset($data['subtotal']) ? (float)$data['subtotal'] : 0.00,
            vat_amount: isset($data['vat_amount']) ? (float)$data['vat_amount'] : 0.00,
            total_price: isset($data['total_price']) ? (float)$data['total_price'] : 0.00,
            currency: $data['currency'] ?? 'EUR',
            vat_percentage: isset($data['vat_percentage']) ? (float)$data['vat_percentage'] : 21.00,
            status: $data['status'] ?? 'CONCEPT',
            expected_delivery: $data['expected_delivery'] ?? null,
            actual_delivery_date: $data['actual_delivery_date'] ?? null,
            ordered_at: $data['ordered_at'] ?? null,
            delivered_at: $data['delivered_at'] ?? null,
            tracking_number: $data['tracking_number'] ?? null,
            hide_prices: (bool)($data['hide_prices'] ?? false),
            notes: $data['notes'] ?? null,
            items: $data['items'] ?? null,
            created_by: isset($data['created_by']) ? (int)$data['created_by'] : null,
            created_at: $data['created_at'] ?? null,
            updated_at: $data['updated_at'] ?? null,
        );
    }
}
