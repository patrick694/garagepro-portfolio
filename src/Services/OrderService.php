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

    /** @return array<string, mixed>|null */
    protected function lockOrderRow(int $orderId): ?array
    {
        return Database::fetchOne('SELECT * FROM orders WHERE id = ? FOR UPDATE', [$orderId]);
    }

    /**
     * Lock de werkorder-rij (GP-041): serialiseert gelijktijdige
     * inkoop-acties op dezelfde werkorder. SQLite (tests) kent geen
     * FOR UPDATE; daar dekt de conditionele claim de race.
     *
     * @return array<string, mixed>|null
     */
    protected function lockWorkorderRow(int $workorderId): ?array
    {
        $lock = Database::getInstance()->getAttribute(\PDO::ATTR_DRIVER_NAME) === 'mysql'
            ? ' FOR UPDATE' : '';
        return Database::fetchOne(
            'SELECT id FROM workorders WHERE id = ?' . $lock,
            [$workorderId]
        );
    }

    /**
     * Claim werkorder-regels atomair (GP-041): alleen regels die nog
     * is_ordered=0 zijn worden geclaimd; een gelijktijdige actie die
     * dezelfde regel al claimde krijgt hem niet nogmaals. Draait in
     * de transactie van de caller, zodat een mislukte order-aanmaak
     * de claim terugrolt.
     *
     * @param int[] $lineIds
     * @return int[] geclaimde regel-ids
     */
    protected function claimWorkorderLines(array $lineIds): array
    {
        $claimed = [];
        foreach ($lineIds as $lineId) {
            $stmt = Database::execute(
                'UPDATE workorder_lines SET is_ordered = 1 WHERE id = ? AND is_ordered = 0',
                [(int) $lineId]
            );
            if ($stmt->rowCount() > 0) {
                $claimed[] = (int) $lineId;
            }
        }
        return $claimed;
    }

    /** @return array<int, array<string, mixed>> */
    protected function lockOrderItems(int $orderId): array
    {
        return Database::fetchAll(
            'SELECT * FROM order_items WHERE order_id = ? FOR UPDATE',
            [$orderId]
        );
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

        // Nummer/status/totalen zijn server-side bij aanmaak
        unset($data['subtotal'], $data['vat_amount'], $data['total_price'], $data['total']);
        $data['order_number'] = $this->repository->generateOrderNumber();
        $data['status'] = 'CONCEPT';
        $data['vat_percentage'] = $data['vat_percentage'] ?? 21.00;
        $data['created_at'] = date('Y-m-d H:i:s');
        $data['updated_at'] = date('Y-m-d H:i:s');

        // Items apart houden
        $items = $data['items'] ?? [];
        unset($data['items']);

        $orderId = $this->repository->create($data);

        // Items toevoegen — ontvangstvelden zijn server-side
        foreach ($items as $item) {
            unset($item['id'], $item['order_id'], $item['received_quantity'], $item['is_received'], $item['total_price']);
            // 'description' is de validator-alias voor part_name; map hem
            // i.p.v. hem stil te droppen in de repository-whitelist.
            if (empty($item['part_name']) && !empty($item['description'])) {
                $item['part_name'] = $item['description'];
            }
            unset($item['description']);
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


    /** Velden die een client via PUT /orders/{id} mag wijzigen. */
    public const ORDER_UPDATE_ALLOWED = [
        'supplier_id', 'workorder_id', 'supplier_reference', 'currency',
        'vat_percentage', 'expected_delivery', 'tracking_number',
        'hide_prices', 'notes',
    ];

    /** Item-velden die een client mag zetten (ontvangst loopt via receive). */
    public const ORDER_ITEM_ALLOWED = [
        'stock_item_id', 'part_code', 'part_name', 'quantity', 'unit_price',
        'currency', 'supplier_part_code', 'notes',
    ];

    /**
     * Whitelist + validatie voor order-update. Status/totalen/nummer zijn
     * server-side en worden geweigerd i.p.v. stil genegeerd.
     *
     * @return array<string, mixed>
     */
    public static function sanitizeOrderUpdate(array $data): array
    {
        $forbidden = array_diff(array_keys($data), self::ORDER_UPDATE_ALLOWED);
        if ($forbidden !== []) {
            throw new ValidationException(
                'Velden niet wijzigbaar via order-update: ' . implode(', ', $forbidden)
            );
        }
        if (
            isset($data['vat_percentage'])
            && (!is_numeric($data['vat_percentage'])
                || (float) $data['vat_percentage'] < 0
                || (float) $data['vat_percentage'] > 100)
        ) {
            throw new ValidationException('vat_percentage moet tussen 0 en 100 liggen');
        }
        if (isset($data['supplier_id']) && (int) $data['supplier_id'] <= 0) {
            throw new ValidationException('supplier_id is ongeldig');
        }
        return $data;
    }

    /**
     * Whitelist + validatie voor order-item create/update.
     * received_quantity/is_received/order_id zijn server-side.
     *
     * @return array<string, mixed>
     */
    public static function sanitizeOrderItem(array $data, bool $isNew): array
    {
        $forbidden = array_diff(array_keys($data), self::ORDER_ITEM_ALLOWED);
        if ($forbidden !== []) {
            throw new ValidationException(
                'Item-velden niet zetbaar: ' . implode(', ', $forbidden)
            );
        }
        if ($isNew && empty($data['part_code'])) {
            throw new ValidationException('part_code is verplicht');
        }
        if (
            isset($data['quantity'])
            && (!is_numeric($data['quantity']) || (float) $data['quantity'] <= 0)
        ) {
            throw new ValidationException('quantity moet groter zijn dan 0');
        }
        if (
            isset($data['unit_price'])
            && (!is_numeric($data['unit_price']) || (float) $data['unit_price'] < 0)
        ) {
            throw new ValidationException('unit_price mag niet negatief zijn');
        }
        return $data;
    }

    public function updateOrder(int $id, array $data): bool
    {
        $existing = $this->repository->findById($id);
        if (!$existing) {
            throw new ResourceNotFoundException('Bestelling niet gevonden');
        }
        $data = self::sanitizeOrderUpdate($data);
        if (
            in_array($existing['status'] ?? '', ['DELIVERED', 'CANCELLED'], true)
            && array_diff(array_keys($data), ['notes']) !== []
        ) {
            throw new ValidationException(
                'Een geleverde/geannuleerde bestelling kan niet meer gewijzigd worden'
            );
        }
        if ($data === []) {
            throw new ValidationException('Geen wijzigbare velden opgegeven');
        }
        $result = $this->repository->update($id, $data);
        if (isset($data['vat_percentage'])) {
            $this->repository->recalculateTotals($id);
        }
        $this->logInfo('Order updated', ['order_id' => $id]);
        return $result;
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
        $this->releaseOrderedLines($id);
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
        if ($newStatus === 'CANCELLED') {
            $this->releaseOrderedLines($id);
        }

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
        if (in_array($order['status'] ?? '', ['DELIVERED', 'CANCELLED'], true)) {
            throw new ValidationException('Items toevoegen kan niet op een geleverde/geannuleerde bestelling');
        }
        $itemData = self::sanitizeOrderItem($itemData, true);
        return $this->repository->addItem($orderId, $itemData);
    }

    /** Item moet bij de order uit de URL horen, anders 422. */
    private function assertItemBelongsToOrder(int $orderId, int $itemId): array
    {
        foreach ($this->repository->getItems($orderId) as $item) {
            if ((int) $item['id'] === $itemId) {
                return $item;
            }
        }
        throw new ValidationException('Item hoort niet bij deze bestelling');
    }

    public function updateOrderItem(int $itemId, array $itemData, ?int $orderId = null): bool
    {
        if ($orderId !== null) {
            $order = $this->repository->findById($orderId);
            if (!$order) {
                throw new ResourceNotFoundException('Bestelling niet gevonden');
            }
            $this->assertItemBelongsToOrder($orderId, $itemId);
            if (in_array($order['status'] ?? '', ['DELIVERED', 'CANCELLED'], true)) {
                throw new ValidationException('Items wijzigen kan niet op een geleverde/geannuleerde bestelling');
            }
        }
        $itemData = self::sanitizeOrderItem($itemData, false);
        if ($itemData === []) {
            throw new ValidationException('Geen wijzigbare item-velden opgegeven');
        }
        return $this->repository->updateItem($itemId, $itemData);
    }

    public function removeOrderItem(int $itemId, ?int $orderId = null): bool
    {
        if ($orderId !== null) {
            $order = $this->repository->findById($orderId);
            if (!$order) {
                throw new ResourceNotFoundException('Bestelling niet gevonden');
            }
            $item = $this->assertItemBelongsToOrder($orderId, $itemId);
            if ((int) ($item['received_quantity'] ?? 0) > 0) {
                throw new ValidationException('Een (deels) ontvangen item kan niet verwijderd worden');
            }
            if (in_array($order['status'] ?? '', ['DELIVERED', 'CANCELLED'], true)) {
                throw new ValidationException('Items verwijderen kan niet op een geleverde/geannuleerde bestelling');
            }
        }
        // Werkorder-regel vrijgeven vóór het item weg is.
        Database::execute(
            'UPDATE workorder_lines SET is_ordered = 0
             WHERE id IN (
                 SELECT workorder_line_id FROM order_items
                 WHERE id = ? AND received_quantity = 0
                   AND workorder_line_id IS NOT NULL
             )',
            [$itemId]
        );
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
        // Eén ontvangstpad: delegeer naar receiveItems (voorraadboeking,
        // cap op besteld aantal, onbekende part_code = fout).
        $result = $this->receiveItems(
            $orderId,
            [['item_id' => $itemId, 'quantity' => $receivedQuantity]],
            $changedBy
        );
        return $result['received_count'] > 0;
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
        // GP-041: alles in één transactie. De werkorder-lock
        // serialiseert gelijktijdige acties en de conditionele claim
        // (is_ordered 0 -> 1) vóór order-aanmaak voorkomt dat twee
        // acties dezelfde regels dubbel bestellen; faalt een order,
        // dan rolt de claim mee terug.
        $this->beginTx();
        try {
            $this->lockWorkorderRow($workorderId);
            $lines = $this->fetchWorkorderLines($workorderId);

            if (empty($lines)) {
                $this->commitTx();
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

                // Claim eerst; alleen geclaimde regels gaan in de order.
                $claimedIds = $this->claimWorkorderLines(
                    array_map(static fn(array $l): int => (int) $l['id'], $items)
                );
                $items = array_values(array_filter(
                    $items,
                    static fn(array $l): bool => in_array((int) $l['id'], $claimedIds, true)
                ));
                if ($items === []) {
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

            $this->commitTx();
        } catch (\Throwable $e) {
            $this->rollbackTx();
            throw $e;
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
    /**
     * Geef werkorder-regels vrij als de inkooporder vervalt, anders
     * blijven ze is_ordered=1 en worden ze nooit opnieuw besteld.
     */
    protected function releaseOrderedLines(int $orderId): void
    {
        Database::execute(
            'UPDATE workorder_lines SET is_ordered = 0
             WHERE id IN (
                 SELECT workorder_line_id FROM order_items
                 WHERE order_id = ? AND received_quantity = 0
                   AND workorder_line_id IS NOT NULL
             )',
            [$orderId]
        );
    }

    protected function markWorkorderLinesOrdered(int $workorderId, ?int $supplierId, int $orderId): void
    {
        Database::execute(
            'UPDATE workorder_lines SET is_ordered = 1
             WHERE workorder_id = ? AND id IN (
                 SELECT workorder_line_id FROM order_items
                 WHERE order_id = ? AND workorder_line_id IS NOT NULL
             )',
            [$workorderId, $orderId]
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
            // Rij-locks + hercontrole: parallelle ontvangst kan niet
            // twee keer dezelfde hoeveelheid in voorraad boeken.
            $lockedOrder = $this->lockOrderRow($orderId);
            if ($lockedOrder !== null) {
                if (!in_array($lockedOrder['status'], $allowedStatuses, true)) {
                    throw new ValidationException('Ontvangst niet (meer) mogelijk voor deze bestelling');
                }
                $order = $lockedOrder;
            }
            $lockedItems = $this->lockOrderItems($orderId);
            if ($lockedItems !== []) {
                $itemMap = [];
                foreach ($lockedItems as $ei) {
                    $itemMap[(int)$ei['id']] = $ei;
                }
            }
            foreach ($receivedItems as $entry) {
                $itemId = (int)($entry['item_id'] ?? 0);
                $qty    = (int)($entry['quantity'] ?? 0);

                // Onbekend item / ongeldig aantal is een fout, geen
                // stille skip: anders denkt de gebruiker dat alles
                // ontvangen is terwijl er niets geboekt werd.
                if (!isset($itemMap[$itemId])) {
                    throw new ValidationException("Onbekend orderitem #{$itemId} voor deze bestelling");
                }
                if ($qty <= 0) {
                    throw new ValidationException("Ontvangen aantal moet groter zijn dan 0 (item #{$itemId})");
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

                // Voorraad ophogen; onbekende part_code = fout met
                // rollback, geen ontvangst zonder voorraadboeking.
                $partCode = trim((string) ($existing['part_code'] ?? ''));
                if ($partCode === '') {
                    throw new ValidationException(
                        "Orderitem #{$itemId} heeft geen part_code; voorraad kan niet geboekt worden"
                    );
                }
                if (!$this->stockService->incrementQuantity($partCode, $qty, $orderId)) {
                    throw new ValidationException(
                        "Onbekende part_code '{$partCode}'; ontvangst niet geboekt"
                    );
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
