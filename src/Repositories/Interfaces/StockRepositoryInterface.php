<?php

declare(strict_types=1);

namespace GaragePro\Repositories\Interfaces;

/**
 * Stock Repository Interface
 */
interface StockRepositoryInterface
{
    public function findById(int $id): ?array;
    public function findByPartCode(string $partCode): ?array;
    public function findAll(): array;
    public function search(string $query): array;
    public function getLowStock(int $threshold): array;
    public function paginate(int $page = 1, int $perPage = 50, array $filters = []): array;
    public function create(array $data): ?int;
    public function update(int $id, array $data): bool;
    public function updateQuantity(int $id, int $quantity): bool;
    public function recordMovement(int $stockId, int $quantity, string $type): ?int;
}
