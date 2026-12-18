<?php

declare(strict_types=1);

namespace GaragePro\Services;

use GaragePro\Core\Database;
use GaragePro\Core\Service;
use GaragePro\Repositories\Implementations\MySQLOrderRepository;
use GaragePro\Repositories\Interfaces\OrderRepositoryInterface;
use GaragePro\Validators\OrderValidator;
use GaragePro\Exceptions\ValidationException;
use GaragePro\Exceptions\ResourceNotFoundException;
use GaragePro\Events\OrderCreatedEvent;
use GaragePro\Events\EventDispatcher;

/**
 * Order Service — V2
 *
 * Business logic voor bestellingen incl. automatisch bestelnummer,
 * statusovergangen met audit trail, ontvangstverwerking en hertelling.
 */
class OrderService extends Service
{
    private OrderRepositoryInterface $repository;
    private StockService $stockService;
    private ?WorkorderStatusService $workorderStatusService;

    /** Toegestane statusovergangen */
    private const STATUS_TRANSITIONS = [
        'CONCEPT'             => ['ORDERED', 'CANCELLED'],
        'ORDERED'             => ['CONFIRMED', 'SHIPPED', 'PARTIALLY_DELIVERED', 'DELIVERED', 'CANCELLED', 'CONCEPT'],
        'CONFIRMED'           => ['SHIPPED', 'PARTIALLY_DELIVERED', 'DELIVERED', 'CANCELLED'],
        'SHIPPED'             => ['PARTIALLY_DELIVERED', 'DELIVERED', 'CANCELLED'],
        'PARTIALLY_DELIVERED' => ['DELIVERED', 'CANCELLED'],
        'DELIVERED'           => ['CANCELLED'],
        'CANCELLED'           => ['CONCEPT'],
    ];

    public function __construct(
        ?OrderRepositoryInterface $repository = null,
        ?StockService $stockService = null,
        ?WorkorderStatusService $workorderStatusService = null
    ) {
        parent::__construct();
        $this->repository             = $repository ?? new MySQLOrderRepository();
        $this->stockService           = $stockService ?? new StockService();
        $this->workorderStatusService = $workorderStatusService;
    }

    protected function beginTx(): void
    {
        Database::beginTransaction();
    }
    protected function commitTx(): void
    {
        Database::commit();
    }
    protected function rollbackTx(): void
    {
        Database::rollback();
    }

    // ── CRUD ────────────────────────────────────────────────────────────

    /**
     * Gepagineerde lijst met optionele filters.
     */
    public function getAllOrders(int $page = 1, int $perPage = 50, array $filters = []): array
    {
        $this->logInfo('Fetching orders', ['page' => $page, 'filters' => $filters]);
        return $this->repository->paginate($page, $perPage, $filters);
    }

    public function getOrderById(int $id): ?array
    {
        $order = $this->repository->findById($id);
        return $order; // findById in V2 repo bevat al items + supplier_name
    }

    public function getOrdersBySupplier(int $supplierId): array
    {
        return $this->repository->findBySupplier($supplierId);
    }

    public function getOrdersByWorkorder(int $workorderId): array
    {
        return $this->repository->findByWorkorder($workorderId);
    }

    public function getOrdersByStatus(string $status): array
    {
        return $this->repository->findByStatus($status);
    }

    /**
     * Maak bestelling aan met automatisch bestelnummer.
     */
    public function createOrder(array $data): ?int
    {
        $validator = new OrderValidator();
        if (!$validator->validate($data)) {
            $this->logError('Order validation failed', $validator->getErrors());
            throw new ValidationException('Validatie mislukt: ' . implode(', ', $validator->getErrorsFlat()));
        }

        // Auto-genereer bestelnummer
        if (empty($data['order_number'])) {
            $data['order_number'] = $this->repository->generateOrderNumber();
        }

        // Defaults
        $data['status'] = $data['status'] ?? 'CONCEPT';
        $data['vat_percentage'] = $data['vat_percentage'] ?? 21.00;
        $data['created_at'] = date('Y-m-d H:i:s');
        $data['updated_at'] = date('Y-m-d H:i:s');

        // Items apart houden
        $items = $data['items'] ?? [];
        unset($data['items']);

        $orderId = $this->repository->create($data);

        // Items toevoegen — totalen worden automatisch herberekend
        foreach ($items as $item) {
            $this->repository->addItem($orderId, $item);
        }

        $this->logInfo('Order created', [
            'order_id' => $orderId,
            'order_number' => $data['order_number'],
            'supplier_id' => $data['supplier_id'] ?? null,
        ]);

        // Event dispatchen
        try {
            $event = new OrderCreatedEvent(
                $orderId,
                $data['supplier_id'] ?? 0,
                $data['workorder_id'] ?? 0,
                ['items_count' => count($items)]
            );
            EventDispatcher::dispatch($event);
        } catch (\Throwable $e) {
            $this->logError('Event dispatch failed', ['error' => $e->getMessage()]);
        }

        return $orderId;
    }

    public function updateOrder(int $id, array $data): bool
    {
        $existing = $this->repository->findById($id);
        if (!$existing) {
            throw new ResourceNotFoundException('Bestelling niet gevonden');
        }

        $data['updated_at'] = date('Y-m-d H:i:s');
        $this->logInfo('Order updated', ['order_id' => $id]);
        return $this->repository->update($id, $data);
    }

    public function deleteOrder(int $id): bool
    {
        $existing = $this->repository->findById($id);
        if (!$existing) {
            throw new ResourceNotFoundException('Bestelling niet gevonden');
        }
        // Alleen concepten mogen verwijderd worden
        if ($existing['status'] !== 'CONCEPT') {
            throw new ValidationException('Alleen conceptbestellingen kunnen verwijderd worden');
        }
        $this->logInfo('Order deleted', ['order_id' => $id]);
        return $this->repository->delete($id);
    }

    // ── Status management ───────────────────────────────────────────────

    /**
     * Wijzig orderstatus met validatie van toegestane overgangen.
     */
    public function updateOrderStatus(int $id, string $newStatus, ?int $changedBy = null, ?string $notes = null): bool
    {
        $order = $this->repository->findById($id);
        if (!$order) {
            throw new ResourceNotFoundException('Bestelling niet gevonden');
        }

        $currentStatus = $order['status'];
        $allowed = self::STATUS_TRANSITIONS[$currentStatus] ?? [];

        if (!in_array($newStatus, $allowed, true)) {
            throw new ValidationException(
                "Statusovergang van '{$currentStatus}' naar '{$newStatus}' is niet toegestaan. " .
                "Toegestaan: " . (empty($allowed) ? 'geen' : implode(', ', $allowed))
            );
        }

        $result = $this->repository->updateStatus($id, $newStatus);

        // Audit trail
        $this->repository->addStatusHistory($id, $currentStatus, $newStatus, $changedBy, $notes);

        $this->logInfo('Order status changed', [
            'order_id' => $id,
            'from' => $currentStatus,
            'to' => $newStatus,
            'changed_by' => $changedBy,
        ]);

        return $result;
    }

    public function getStatusHistory(int $orderId): array
    {
        return $this->repository->getStatusHistory($orderId);
    }

    // ── Items ───────────────────────────────────────────────────────────

    public function addOrderItem(int $orderId, array $itemData): ?int
    {
        $order = $this->repository->findById($orderId);
        if (!$order) {
            throw new ResourceNotFoundException('Bestelling niet gevonden');
        }
        $itemId = $this->repository->addItem($orderId, $itemData);
        // Totalen worden automatisch herberekend in repository
        return $itemId;
    }

    public function updateOrderItem(int $itemId, array $itemData): bool
    {
        $result = $this->repository->updateItem($itemId, $itemData);
        return $result;
    }

    public function removeOrderItem(int $itemId): bool
    {
        return $this->repository->removeItem($itemId);
    }

    public function getOrderItems(int $orderId): array
    {
        return $this->repository->getItems($orderId);
    }

    // ── Ontvangstverwerking ─────────────────────────────────────────────

    /**
     * Verwerk ontvangst van een item. Wanneer alle items ontvangen zijn,
     * wordt de bestelling automatisch op GELEVERD gezet.
     */
    public function receiveItem(int $orderId, int $itemId, int $receivedQuantity, ?int $changedBy = null): bool
    {
        $order = $this->repository->findById($orderId);
        if (!$order) {
            throw new ResourceNotFoundException('Bestelling niet gevonden');
        }

        if (!in_array($order['status'], ['ORDERED', 'CONFIRMED', 'SHIPPED', 'PARTIALLY_DELIVERED'], true)) {
            throw new ValidationException('Kan alleen items ontvangen voor bestelde bestellingen');
        }

        // Update item
        $this->repository->updateItem($itemId, [
            'received_quantity' => $receivedQuantity,
            'is_received' => 1,
        ]);

        // Check of alle items ontvangen zijn
        $items = $this->repository->getItems($orderId);
        $allReceived = true;
        $anyReceived = false;

        foreach ($items as $item) {
            if (!empty($item['is_received'])) {
                $anyReceived = true;
            } else {
                $allReceived = false;
            }
        }

        // Automatische statusovergang
        if ($allReceived) {
            $this->updateOrderStatus($orderId, 'DELIVERED', $changedBy, 'Alle items ontvangen');
        } elseif ($anyReceived && in_array($order['status'], ['ORDERED', 'CONFIRMED', 'SHIPPED'], true)) {
            $this->updateOrderStatus($orderId, 'PARTIALLY_DELIVERED', $changedBy, 'Deels ontvangen');
        }

        return true;
    }

    // ── Inkoop: werkorder → inkooporders ───────────────────────────────────

    /**
     * Maak automatisch inkooporders aan vanuit alle niet-bestelde werkorder-regels.
     *
     * Groepeert werkorder_lines per leverancier. Elke leverancier krijgt
     * een eigen order in status CONCEPT. Regels zonder leverancier worden
     * apart gegroepeerd (supplier_id = null).
     *
     * @param  int   $workorderId
     * @return array [['supplier_id' => ?int, 'order_id' => int, 'items_count' => int], ...]
     */
    public function createFromWorkOrder(int $workorderId): array
    {
        $lines = $this->fetchWorkorderLines($workorderId);

        if (empty($lines)) {
            return [];
        }

        // Groepeer per leverancier (null = onbekend)
        $bySupplier = [];
        foreach ($lines as $line) {
            $key = isset($line['supplier_id']) ? (string)(int)$line['supplier_id'] : '__none__';
            $bySupplier[$key][] = $line;
        }

        $created = [];

        foreach ($bySupplier as $supplierKey => $items) {
            $supplierId = ($supplierKey === '__none__') ? null : (int)$supplierKey;
            if ($supplierId === null) {
                $this->logWarning('createFromWorkOrder: regels zonder leverancier overgeslagen', [
                    'workorder_id' => $workorderId, 'lines' => count($items),
                ]);
                continue;
            }

            $orderItems = array_map(fn(array $l) => [
                'part_code'         => !empty($l['part_code']) ? $l['part_code'] : 'WO-LINE-' . $l['id'],
                'part_name'         => $l['description'] ?? 'Onderdeel',
                'quantity'          => max(1, (int)ceil((float)($l['quantity'] ?? 1))),
                'unit_price'        => (float)($l['purchase_price'] ?? $l['unit_price'] ?? 0.00),
                'stock_item_id'     => !empty($l['stock_item_id']) ? (int)$l['stock_item_id'] : null,
                'workorder_line_id' => (int)$l['id'],
                'is_on_workorder'   => 1,
            ], $items);

            $orderId = $this->createOrder([
                'supplier_id'  => $supplierId,
                'workorder_id' => $workorderId,
                'status'       => 'CONCEPT',
                'notes'        => "Automatisch aangemaakt vanuit werkorder #{$workorderId}",
                'items'        => $orderItems,
            ]);

            if ($orderId) {
                $created[] = [
                    'supplier_id' => $supplierId,
                    'order_id'    => $orderId,
                    'items_count' => count($items),
                ];
                $this->markWorkorderLinesOrdered($workorderId, $supplierId, $orderId);
            }
        }

        $this->logInfo('createFromWorkOrder voltooid', [
            'workorder_id'   => $workorderId,
            'orders_created' => count($created),
        ]);

        return $created;
    }

    /**
     * Haal niet-bestelde regels van een werkorder op.
     * Protected — wordt overschreven in unit-tests (geen DB nodig).
     */
    protected function fetchWorkorderLines(int $workorderId): array
    {
        return Database::fetchAll(
            'SELECT wl.*, si.part_code, si.supplier_id, si.purchase_price
             FROM workorder_lines wl
             LEFT JOIN stock_items si ON si.id = wl.stock_item_id
             WHERE wl.workorder_id = ? AND wl.is_ordered = 0 AND wl.type = ?',
            [$workorderId, 'onderdeel']
        );
    }

    /**
     * Markeer werkorder-regels als besteld na aanmaak inkooporder.
     * Protected — overschrijfbaar in tests.
     */
    protected function markWorkorderLinesOrdered(int $workorderId, ?int $supplierId, int $orderId): void
    {
        Database::execute(
            'UPDATE workorder_lines wl JOIN order_items oi ON oi.workorder_line_id = wl.id
             SET wl.is_ordered = 1 WHERE oi.order_id = ? AND wl.workorder_id = ?',
            [$orderId, $workorderId]
        );
    }

    /**
     * Bulk-ontvangst van bestelde items.
     *
     * Per item:
     *  1. Verhoogt received_quantity in order_items
     *  2. Belt StockService::incrementQuantity voor voorraad-update
     *  3. Bij volledige ontvangst: orderstatus → DELIVERED
     *  4. Als werkorder gekoppeld én alles ontvangen: werkorder WAITING_PARTS → IN_PROGRESS
     *
     * @param  int        $orderId
     * @param  array      $receivedItems  [['item_id' => int, 'quantity' => int], ...]
     * @param  int|null   $changedBy
     * @return array      ['received_count' => int, 'all_received' => bool, 'workorder_updated' => bool]
     */
    public function receiveItems(int $orderId, array $receivedItems, ?int $changedBy = null): array
    {
        $order = $this->repository->findById($orderId);
        if (!$order) {
            throw new ResourceNotFoundException('Bestelling niet gevonden');
        }

        $allowedStatuses = ['ORDERED', 'CONFIRMED', 'SHIPPED', 'PARTIALLY_DELIVERED'];
        if (!in_array($order['status'], $allowedStatuses, true)) {
            throw new ValidationException(
                "Ontvangst alleen mogelijk voor bestelde orders. Huidige status: {$order['status']}"
            );
        }

        // Bestaande items als id-lookup map
        $existingItems = $this->repository->getItems($orderId);
        $itemMap = [];
        foreach ($existingItems as $ei) {
            $itemMap[(int)$ei['id']] = $ei;
        }

        $receivedCount = 0;

        $this->beginTx();
        try {
            foreach ($receivedItems as $entry) {
                $itemId = (int)($entry['item_id'] ?? 0);
                $qty    = (int)($entry['quantity'] ?? 0);

                if ($qty <= 0 || !isset($itemMap[$itemId])) {
                    continue;
                }

                $existing        = $itemMap[$itemId];
                $orderedQty      = (int)$existing['quantity'];
                $qty             = min($qty, max(0, $orderedQty - (int)$existing['received_quantity']));
                if ($qty <= 0) {
                    continue;
                }
                $newReceived     = (int)$existing['received_quantity'] + $qty;
                $isFullyReceived = $newReceived >= $orderedQty;

                // Boek ontvangst in order_items
                $this->repository->updateItem($itemId, [
                'received_quantity' => $newReceived,
                'is_received'       => $isFullyReceived ? 1 : 0,
                ]);

                // In-memory map bijwerken voor completion-check hieronder
                $itemMap[$itemId]['received_quantity'] = $newReceived;
                $itemMap[$itemId]['is_received']        = $isFullyReceived;

                // Voorraad ophogen (niet fataal als part_code onbekend)
                $partCode = $existing['part_code'] ?? '';
                if ($partCode !== '') {
                    $this->stockService->incrementQuantity($partCode, $qty, $orderId);
                }

                $receivedCount++;
            }

        // Volledigheidcheck
            $allReceived = !empty($itemMap) && array_reduce(
                $itemMap,
                fn(bool $carry, array $item) => $carry && ((int)$item['received_quantity'] >= (int)$item['quantity']),
                true
            );
            $anyReceived = array_reduce(
                $itemMap,
                fn(bool $carry, array $item) => $carry || ((int)$item['received_quantity'] > 0),
                false
            );

        // Order-status bijwerken
            if ($allReceived) {
                $this->updateOrderStatus($orderId, 'DELIVERED', $changedBy, 'Alle items ontvangen via bulk-ontvangst');
            } elseif ($anyReceived && in_array($order['status'], ['ORDERED', 'CONFIRMED', 'SHIPPED'], true)) {
                $this->updateOrderStatus($orderId, 'PARTIALLY_DELIVERED', $changedBy, 'Deels ontvangen via bulk-ontvangst');
            }

            $this->commitTx();
        } catch (\Throwable $e) {
            $this->rollbackTx();
            throw $e;
        }

        // Werkorder van WAITING_PARTS naar IN_PROGRESS bij volledige ontvangst
        $workorderUpdated = false;
        if ($allReceived && !empty($order['workorder_id']) && $this->workorderStatusService !== null) {
            $systemUser = ['user_id' => 0, 'name' => 'Systeem (inkoop)', 'role' => 'admin'];
            try {
                $result = $this->workorderStatusService->change(
                    (int)$order['workorder_id'],
                    'IN_PROGRESS',
                    $systemUser,
                    'Onderdelen ontvangen — automatische statuswissel'
                );
                $workorderUpdated = true;
            } catch (\Throwable $e) {
                $this->logWarning('receiveItems: werkorder-statuswissel mislukt', [
                    'workorder_id' => $order['workorder_id'],
                    'error'        => $e->getMessage(),
                ]);
            }
        }

        $this->logInfo('receiveItems voltooid', [
            'order_id'          => $orderId,
            'received_count'    => $receivedCount,
            'all_received'      => $allReceived,
            'workorder_updated' => $workorderUpdated,
        ]);

        return [
            'received_count'    => $receivedCount,
            'all_received'      => $allReceived,
            'workorder_updated' => $workorderUpdated,
        ];
    }
}
