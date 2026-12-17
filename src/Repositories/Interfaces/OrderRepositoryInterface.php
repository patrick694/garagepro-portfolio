<?php

/**
 * Order Repository Interface.
 *
 * @category Repository
 * @package  GaragePro\Repositories\Interfaces
 * @author   Patrick <patrick@garagepro.local>
 * @license  MIT https://opensource.org/licenses/MIT
 * @link     https://garagepro.local
 */

declare(strict_types=1);

namespace GaragePro\Repositories\Interfaces;

/**
 * Order Repository Interface
 *
 * @category Repository
 * @package  GaragePro\Repositories\Interfaces
 * @author   Patrick <patrick@garagepro.local>
 * @license  MIT https://opensource.org/licenses/MIT
 * @link     https://garagepro.local
 */
interface OrderRepositoryInterface
{
    public function findById(int $id): ?array;
    public function findAll(): array;
    public function findBySupplier(int $supplierId): array;
    public function findByWorkorder(int $workorderId): array;
    public function findByStatus(string $status): array;
    public function create(array $data): ?int;
    public function update(int $id, array $data): bool;
    public function updateStatus(int $id, string $status): bool;
    public function delete(int $id): bool;
    public function getItems(int $orderId): array;
    public function addItem(int $orderId, array $itemData): ?int;
    public function updateItem(int $itemId, array $data): bool;
    public function removeItem(int $itemId): bool;
    public function paginate(int $page = 1, int $perPage = 50, array $filters = []): array;
    public function generateOrderNumber(): string;
    public function addStatusHistory(int $orderId, ?string $oldStatus, string $newStatus, ?int $changedBy = null, ?string $notes = null): void;
    public function getStatusHistory(int $orderId): array;
    public function recalculateTotals(int $orderId): void;
}
