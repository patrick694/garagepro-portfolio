<?php

declare(strict_types=1);

namespace GaragePro\Models\DTOs;

/**
 * Order Item Data Transfer Object
 */
class OrderItemDTO
{
    public function __construct(
        public ?int $id = null,
        public ?int $order_id = null,
        public ?int $stock_item_id = null,
        public ?string $part_code = null,
        public ?string $part_name = null,
        public ?int $quantity = null,
        public ?float $unit_price = null,
        public ?float $total_price = null,
        public ?int $received_quantity = 0,
        public ?bool $is_received = false,
        public ?string $supplier_part_code = null,
        public ?string $notes = null,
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
            order_id: $data['order_id'] ?? null,
            stock_item_id: isset($data['stock_item_id']) ? (int)$data['stock_item_id'] : null,
            part_code: $data['part_code'] ?? null,
            part_name: $data['part_name'] ?? null,
            quantity: isset($data['quantity']) ? (int)$data['quantity'] : null,
            unit_price: isset($data['unit_price']) ? (float)$data['unit_price'] : null,
            total_price: isset($data['total_price']) ? (float)$data['total_price'] : null,
            received_quantity: (int)($data['received_quantity'] ?? 0),
            is_received: (bool)($data['is_received'] ?? false),
            supplier_part_code: $data['supplier_part_code'] ?? null,
            notes: $data['notes'] ?? null,
        );
    }
}
