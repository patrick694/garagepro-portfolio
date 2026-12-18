<?php

declare(strict_types=1);

namespace GaragePro\Services;

use GaragePro\Core\Service;
use GaragePro\Repositories\Implementations\MySQLStockRepository;

/**
 * StockService — Voorraadbeheer
 *
 * Wraps MySQLStockRepository met business-logica voor voorraadmutaties.
 */
class StockService extends Service
{
    private MySQLStockRepository $repo;

    public function __construct(?MySQLStockRepository $repo = null)
    {
        parent::__construct();
        $this->repo = $repo ?? new MySQLStockRepository();
    }

    /**
     * Verhoog de voorraad van een artikel (ontvangst inkooporder).
     */
    public function incrementQuantity(
        string $partCode,
        int $quantity,
        ?int $orderId = null,
        string $notes = ''
    ): bool {
        if ($quantity <= 0) {
            $this->logWarning('StockService::incrementQuantity — qty<=0', [
                'part_code' => $partCode,
                'quantity'  => $quantity,
            ]);
            return false;
        }

        $item = $this->repo->findByPartCode($partCode);
        if (!$item) {
            $this->logWarning('StockService::incrementQuantity — onderdeel niet gevonden', [
                'part_code' => $partCode,
            ]);
            return false;
        }

        if (!$this->repo->updateQuantity((int)$item['id'], $quantity)) {
            return false;
        }
        $movementId = $this->repo->recordMovement((int)$item['id'], $quantity, 'IN');

        if ($orderId && $movementId) {
            $this->updateMovementOrderRef($movementId, $orderId, $notes);
        }

        $this->logInfo('Voorraad verhoogd', [
            'part_code'   => $partCode,
            'quantity'    => $quantity,
            'stock_id'    => $item['id'],
            'order_id'    => $orderId,
            'movement_id' => $movementId,
        ]);

        return true;
    }

    /**
     * Verminder de voorraad (gebruik in werkorder / verbruik).
     */
    public function decrementQuantity(string $partCode, int $quantity): bool
    {
        if ($quantity <= 0) {
            return false;
        }

        $item = $this->repo->findByPartCode($partCode);
        if (!$item) {
            return false;
        }

        if (!$this->repo->updateQuantity((int)$item['id'], -$quantity)) {
            return false; // onvoldoende voorraad, nooit negatief
        }
        $this->repo->recordMovement((int)$item['id'], $quantity, 'OUT');

        return true;
    }

    public function findByPartCode(string $partCode): ?array
    {
        return $this->repo->findByPartCode($partCode);
    }

    public function getLowStockItems(): array
    {
        return $this->repo->getLowStock(0);
    }

    /**
     * Koppel een supplier_order_id aan een bestaand stock_movement record.
     * Faling is non-fatal (wordt alleen gelogd).
     */
    protected function updateMovementOrderRef(int $movementId, int $orderId, string $notes = ''): void
    {
        try {
            $data = ['supplier_order_id' => $orderId];
            if ($notes !== '') {
                $data['notes'] = $notes;
            }
            $setClause = implode(', ', array_map(fn($k) => "{$k} = ?", array_keys($data)));
            $params    = array_values($data);
            $params[]  = $movementId;
            \GaragePro\Core\Database::execute(
                "UPDATE stock_movements SET {$setClause} WHERE id = ?",
                $params
            );
        } catch (\Throwable $e) {
            $this->logWarning('StockService: supplier_order_id koppeling mislukt', [
                'movement_id' => $movementId,
                'order_id'    => $orderId,
                'error'       => $e->getMessage(),
            ]);
        }
    }
}
