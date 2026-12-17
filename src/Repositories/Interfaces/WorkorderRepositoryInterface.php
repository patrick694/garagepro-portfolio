<?php

declare(strict_types=1);

namespace GaragePro\Repositories\Interfaces;

/**
 * Workorder Repository Interface
 */
interface WorkorderRepositoryInterface
{
    public function findById(int $id): ?array;
    public function findAll(): array;
    public function findByStatus(string $status): array;
    public function findByCustomer(int $customerId): array;
    public function search(string $query): array;
    public function paginate(int $page = 1, int $perPage = 50, array $filters = []): array;
    public function create(array $data): ?int;
    public function update(int $id, array $data): bool;
    public function updateStatus(int $id, string $status): bool;
    public function getSupplierOrders(int $workorderId): array;
}
