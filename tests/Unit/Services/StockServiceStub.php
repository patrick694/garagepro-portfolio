<?php

declare(strict_types=1);

namespace GaragePro\Services;

/**
 * Minimal StockService stub — used only to provide a class definition so that
 * PHPUnit can generate mocks in OrderServiceTest without touching the database.
 *
 * The real implementation lives in src/Services/StockService.php.
 */
class StockService
{
    public function incrementQuantity(
        string $partCode,
        int $quantity,
        ?int $orderId = null,
        string $notes = ''
    ): bool {
        return true;
    }

    public function decrementQuantity(string $partCode, int $quantity): bool
    {
        return true;
    }

    public function findByPartCode(string $partCode): ?array
    {
        return null;
    }

    public function getLowStockItems(): array
    {
        return [];
    }
}
