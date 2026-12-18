<?php

declare(strict_types=1);

namespace GaragePro\Adapters\Implementations;

use GaragePro\Adapters\SupplierAdapterInterface;
use GaragePro\Core\Logger;

/**
 * Mock Supplier Adapter for Testing
 */
class MockSupplierAdapter implements SupplierAdapterInterface
{
    private Logger $logger;

    public function __construct()
    {
        $this->logger = new Logger();
    }

    public function getSupplierInfo(): array
    {
        return [
            'name' => 'Mock Supplier',
            'type' => 'mock',
            'available' => true,
        ];
    }

    public function checkAvailability(string $partCode, int $quantity): array
    {
        // Mock: Always available
        return [
            'available' => true,
            'quantity' => $quantity,
            'delivery_days' => 3,
        ];
    }

    public function getPrice(string $partCode, int $quantity): ?float
    {
        // Mock: Generate random price
        return rand(10, 500) + (rand(0, 99) / 100);
    }

    public function placeOrder(array $items): array
    {
        // Mock: Generate order reference
        $reference = 'MOCK-' . date('YmdHis') . '-' . rand(1000, 9999);

        $this->logger->info('Mock order placed', [
            'reference' => $reference,
            'items_count' => count($items),
        ]);

        return [
            'success' => true,
            'supplier_reference' => $reference,
            'estimated_delivery' => date('Y-m-d', strtotime('+3 days')),
            'total_price' => array_sum(array_map(fn($item) => $item['unit_price'] * $item['quantity'], $items)),
        ];
    }

    public function getOrderStatus(string $supplierReference): array
    {
        // Mock: Return random status
        $statuses = ['pending', 'processing', 'shipped', 'delivered'];
        $status = $statuses[array_rand($statuses)];

        return [
            'status' => $status,
            'tracking_number' => 'MOCK-' . strtoupper(bin2hex(random_bytes(4))),
            'estimated_delivery' => date('Y-m-d', strtotime('+1 day')),
        ];
    }

    public function cancelOrder(string $supplierReference): bool
    {
        $this->logger->info('Mock order cancelled', [
            'reference' => $supplierReference,
        ]);

        return true;
    }
}
