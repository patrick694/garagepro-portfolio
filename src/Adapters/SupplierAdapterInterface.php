<?php

declare(strict_types=1);

namespace GaragePro\Adapters;

/**
 * Supplier Adapter Interface
 */
interface SupplierAdapterInterface
{
    /**
     * Get supplier info
     */
    public function getSupplierInfo(): array;

    /**
     * Check availability of part
     */
    public function checkAvailability(string $partCode, int $quantity): array;

    /**
     * Get price quote
     */
    public function getPrice(string $partCode, int $quantity): ?float;

    /**
     * Place order
     */
    public function placeOrder(array $items): array;

    /**
     * Get order status
     */
    public function getOrderStatus(string $supplierReference): array;

    /**
     * Cancel order
     */
    public function cancelOrder(string $supplierReference): bool;
}
