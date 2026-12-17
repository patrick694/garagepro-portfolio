<?php

declare(strict_types=1);

namespace GaragePro\Models\DTOs;

/**
 * Stock Data Transfer Object
 */
class StockDTO
{
    public function __construct(
        public ?int $id = null,
        public ?string $part_code = null,
        public ?string $part_name = null,
        public ?int $quantity = null,
        public ?int $minimum_quantity = null,
        public ?string $location = null,
        public ?float $unit_cost = null,
        public ?string $last_updated = null,
        public ?int $supplier_id = null,
    ) {
    }

    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'part_code' => $this->part_code,
            'part_name' => $this->part_name,
            'quantity' => $this->quantity,
            'minimum_quantity' => $this->minimum_quantity,
            'location' => $this->location,
            'unit_cost' => $this->unit_cost,
            'last_updated' => $this->last_updated,
            'supplier_id' => $this->supplier_id,
        ];
    }

    public static function fromArray(array $data): self
    {
        return new self(
            id: $data['id'] ?? null,
            part_code: $data['part_code'] ?? null,
            part_name: $data['part_name'] ?? null,
            quantity: $data['quantity'] ?? null,
            minimum_quantity: $data['minimum_quantity'] ?? null,
            location: $data['location'] ?? null,
            unit_cost: $data['unit_cost'] ?? null,
            last_updated: $data['last_updated'] ?? null,
            supplier_id: $data['supplier_id'] ?? null,
        );
    }
}
