<?php

declare(strict_types=1);

namespace GaragePro\Tests\Unit\Services;

use GaragePro\Exceptions\ResourceNotFoundException;
use GaragePro\Exceptions\ValidationException;
use GaragePro\Repositories\Interfaces\OrderRepositoryInterface;
use GaragePro\Services\OrderService;
use GaragePro\Services\StockService;
use GaragePro\Services\WorkorderStatusService;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\MockObject\MockObject;

// Load a minimal stub so PHPUnit can build mocks even when the real
// src/Services/StockService.php is not yet present on disk.
if (!class_exists(\GaragePro\Services\StockService::class)) {
    require_once __DIR__ . '/StockServiceStub.php';
}

/**
 * OrderServiceTest
 *
 * Pure unit-tests: geen DB, geen bestanden van schijf.
 * Alle repository- en service-afhankelijkheden worden gemockt.
 *
 * Testgroepen:
 *   A) createFromWorkOrder()  — groepering per leverancier, aanmaak orders
 *   B) receiveItems()         — ontvangst, stock-update, status-overgangen
 *   C) Bestaande logica       — status-overgang validatie, verwijder-beveiliging
 */
#[AllowMockObjectsWithoutExpectations]
class OrderServiceTest extends TestCase
{
    // ── Fixtures ────────────────────────────────────────────────────────────

    /**
     * Standaard bestelling in status ORDERED met 2 items.
     */
    private function orderFixture(string $status = 'ORDERED', ?int $workorderId = null): array
    {
        return [
            'id'          => 10,
            'status'      => $status,
            'supplier_id' => 3,
            'workorder_id' => $workorderId,
        ];
    }

    /**
     * Twee bestelde items, nog niets ontvangen.
     */
    private function itemsFixture(): array
    {
        return [
            [
                'id'                => 1,
                'order_id'          => 10,
                'part_code'         => 'OIL-5W30',
                'quantity'          => 4,
                'received_quantity' => 0,
                'is_received'       => false,
            ],
            [
                'id'                => 2,
                'order_id'          => 10,
                'part_code'         => 'FILT-OIL',
                'quantity'          => 1,
                'received_quantity' => 0,
                'is_received'       => false,
            ],
        ];
    }

    /**
     * Maak een OrderService-subklasse waarvan fetchWorkorderLines is overschreven.
     * markWorkorderLinesOrdered doet niets (geen DB nodig in tests).
     *
     * @param  array                   $lines       Teruggegeven door fetchWorkorderLines
     * @param  OrderRepositoryInterface $repo
     * @param  (StockService&MockObject)|null  $stock
     * @param  WorkorderStatusService|null $wos
     */
    private function makeServiceWithFixtureLines(
        array $lines,
        OrderRepositoryInterface $repo,
        ?StockService $stock = null,
        ?WorkorderStatusService $wos = null
    ): OrderService {
        $stock ??= $this->createMock(StockService::class);

        return new class ($lines, $repo, $stock, $wos) extends OrderService {
            private array $fixedLines;

            public function __construct(
                array $lines,
                OrderRepositoryInterface $repo,
                StockService $stock,
                ?WorkorderStatusService $wos
            ) {
                $this->fixedLines = $lines;
                parent::__construct($repo, $stock, $wos);
            }

            protected function fetchWorkorderLines(int $workorderId): array
            {
                return $this->fixedLines;
            }

            protected function markWorkorderLinesOrdered(int $wid, ?int $sid, int $oid): void
            {
                // Geen DB-aanroep in tests
            }
            protected function lockWorkorderRow(int $workorderId): ?array
            {
                return $workorderId > 0 ? ['id' => $workorderId] : null;
            }
            protected function claimWorkorderLines(array $lineIds): array
            {
                return array_map('intval', $lineIds);
            }
            protected function beginTx(): void
            {
            }
            protected function commitTx(): void
            {
            }
            protected function rollbackTx(): void
            {
            }
            protected function lockOrderRow(int $orderId): ?array
            {
                return null;
            }
            protected function lockOrderItems(int $orderId): array
            {
                return [];
            }
        };
    }

    /**
     * Maak een basis OrderService met gemockte repository + stock.
     */
    private function makeService(
        OrderRepositoryInterface $repo,
        ?StockService $stock = null,
        ?WorkorderStatusService $wos = null
    ): OrderService {
        $stock ??= $this->createMock(StockService::class);
        return new class ($repo, $stock, $wos) extends OrderService {
            protected function beginTx(): void
            {
            }
            protected function commitTx(): void
            {
            }
            protected function rollbackTx(): void
            {
            }
            protected function lockOrderRow(int $orderId): ?array
            {
                return null;
            }
            protected function lockOrderItems(int $orderId): array
            {
                return [];
            }
        };
    }

    // =========================================================================
    // A) createFromWorkOrder
    // =========================================================================

    public function testCreateFromWorkOrderReturnsEmptyArrayWhenNoLines(): void
    {
        /** @var OrderRepositoryInterface&MockObject $repo */
        $repo    = $this->createMock(OrderRepositoryInterface::class);
        $service = $this->makeServiceWithFixtureLines([], $repo);

        $result = $service->createFromWorkOrder(99);

        $this->assertSame([], $result);
    }

    public function testCreateFromWorkOrderGroupsBySupplierAndCreatesOneOrderPerSupplier(): void
    {
        $lines = [
            ['id' => 11, 'supplier_id' => 1, 'part_code' => 'OIL-1L',  'description' => 'Motorolie',       'quantity' => 2, 'buy_price_unit' => 8.50],
            ['id' => 12, 'supplier_id' => 1, 'part_code' => 'FILT-A',  'description' => 'Oliefilter',       'quantity' => 1, 'buy_price_unit' => 12.00],
            ['id' => 13, 'supplier_id' => 2, 'part_code' => 'PAD-FR',  'description' => 'Remblokken voor',  'quantity' => 4, 'buy_price_unit' => 25.00],
        ];

        /** @var OrderRepositoryInterface&MockObject $repo */
        $repo = $this->createMock(OrderRepositoryInterface::class);
        $repo->method('generateOrderNumber')->willReturnOnConsecutiveCalls('BES-001', 'BES-002');
        $repo->method('create')->willReturnOnConsecutiveCalls(42, 43);
        $repo->method('addItem')->willReturn(1);
        $repo->method('recalculateTotals');

        $service = $this->makeServiceWithFixtureLines($lines, $repo);
        $result  = $service->createFromWorkOrder(7);

        // Twee leveranciers → twee orders
        $this->assertCount(2, $result);

        // Leverancier 1: 2 regels
        $this->assertSame(1, $result[0]['supplier_id']);
        $this->assertSame(2, $result[0]['items_count']);
        $this->assertIsInt($result[0]['order_id']);

        // Leverancier 2: 1 regel
        $this->assertSame(2, $result[1]['supplier_id']);
        $this->assertSame(1, $result[1]['items_count']);
    }

    public function testCreateFromWorkOrderSkipsLinesWithoutSupplier(): void
    {
        $lines = [
            ['supplier_id' => null, 'part_code' => 'MISC-1', 'description' => 'Borgring',   'quantity' => 10, 'buy_price_unit' => 0.50],
            ['part_code'   => 'MISC-2',                       'description' => 'Stelmoer',   'quantity' => 5,  'buy_price_unit' => 1.20],
        ];

        /** @var OrderRepositoryInterface&MockObject $repo */
        $repo = $this->createMock(OrderRepositoryInterface::class);
        $repo->method('generateOrderNumber')->willReturn('BES-003');
        $repo->method('create')->willReturn(50);
        $repo->method('addItem')->willReturn(1);
        $repo->method('recalculateTotals');

        $service = $this->makeServiceWithFixtureLines($lines, $repo);
        $result  = $service->createFromWorkOrder(7);

        // Zonder leverancier geen order (supplier_id NOT NULL)
        $this->assertCount(0, $result);
    }

    public function testCreateFromWorkOrderReturnsOrderIds(): void
    {
        $lines = [
            ['id' => 21, 'supplier_id' => 5, 'part_code' => 'X1', 'description' => 'Onderdeel X', 'quantity' => 1, 'buy_price_unit' => 10.00],
        ];

        /** @var OrderRepositoryInterface&MockObject $repo */
        $repo = $this->createMock(OrderRepositoryInterface::class);
        $repo->method('generateOrderNumber')->willReturn('BES-100');
        $repo->method('create')->willReturn(77);
        $repo->method('addItem')->willReturn(1);
        $repo->method('recalculateTotals');

        $service = $this->makeServiceWithFixtureLines($lines, $repo);
        $result  = $service->createFromWorkOrder(12);

        $this->assertSame(77, $result[0]['order_id']);
    }

    // =========================================================================
    // B) receiveItems
    // =========================================================================

    public function testReceiveItemsThrowsResourceNotFoundForMissingOrder(): void
    {
        /** @var OrderRepositoryInterface&MockObject $repo */
        $repo = $this->createMock(OrderRepositoryInterface::class);
        $repo->method('findById')->willReturn(null);

        $service = $this->makeService($repo);

        $this->expectException(ResourceNotFoundException::class);
        $service->receiveItems(999, [['item_id' => 1, 'quantity' => 1]]);
    }

    public function testReceiveItemsThrowsValidationExceptionForWrongStatus(): void
    {
        /** @var OrderRepositoryInterface&MockObject $repo */
        $repo = $this->createMock(OrderRepositoryInterface::class);
        $repo->method('findById')->willReturn($this->orderFixture('CONCEPT'));

        $service = $this->makeService($repo);

        $this->expectException(ValidationException::class);
        $service->receiveItems(10, [['item_id' => 1, 'quantity' => 1]]);
    }

    public function testReceiveItemsRejectsZeroOrNegativeQuantityEntries(): void
    {
        // Audit v2 batch 6: geen stille skip meer bij ontvangst.
        /** @var OrderRepositoryInterface&MockObject $repo */
        $repo = $this->createMock(OrderRepositoryInterface::class);
        $repo->method('findById')->willReturn($this->orderFixture('ORDERED'));
        $repo->method('getItems')->willReturn($this->itemsFixture());

        $service = $this->makeService($repo);
        $this->expectException(ValidationException::class);
        $service->receiveItems(10, [
            ['item_id' => 1, 'quantity' => 0],
        ]);
    }

    public function testReceiveItemsReturnsExpectedStructureKeys(): void
    {
        /** @var OrderRepositoryInterface&MockObject $repo */
        $repo = $this->createMock(OrderRepositoryInterface::class);
        $repo->method('findById')->willReturn($this->orderFixture('ORDERED'));
        $repo->method('getItems')->willReturn([]);

        $service = $this->makeService($repo);
        $result  = $service->receiveItems(10, []);

        $this->assertArrayHasKey('received_count', $result);
        $this->assertArrayHasKey('all_received', $result);
        $this->assertArrayHasKey('workorder_updated', $result);
    }

    public function testReceiveItemsPartialDeliverySetsPartiallyDeliveredStatus(): void
    {
        $items = $this->itemsFixture(); // 2 items, quantity 4 en 1

        /** @var OrderRepositoryInterface&MockObject $repo */
        $repo = $this->createMock(OrderRepositoryInterface::class);
        $repo->method('findById')->willReturn($this->orderFixture('ORDERED'));
        $repo->method('getItems')->willReturn($items);
        $repo->method('updateItem')->willReturn(true);
        $repo->method('updateStatus')->willReturn(true);
        $repo->method('addStatusHistory');
        $repo->method('recalculateTotals');

        /** @var StockService&MockObject $stock */
        $stock = $this->createMock(StockService::class);
        $stock->method('incrementQuantity')->willReturn(true);

        $service = $this->makeService($repo, $stock);

        // Ontvang alleen item 1 (gedeeltelijk)
        $result = $service->receiveItems(10, [['item_id' => 1, 'quantity' => 4]]);

        $this->assertSame(1, $result['received_count']);
        $this->assertFalse($result['all_received']);
        $this->assertFalse($result['workorder_updated']);
    }

    public function testReceiveItemsFullReceiptSetsDeliveredStatusAndReturnsTrueForAllReceived(): void
    {
        $items = [
            ['id' => 1, 'order_id' => 10, 'part_code' => 'OIL-5W30', 'quantity' => 4, 'received_quantity' => 0, 'is_received' => false],
            ['id' => 2, 'order_id' => 10, 'part_code' => 'FILT-OIL', 'quantity' => 1, 'received_quantity' => 0, 'is_received' => false],
        ];

        /** @var OrderRepositoryInterface&MockObject $repo */
        $repo = $this->createMock(OrderRepositoryInterface::class);
        $repo->method('findById')->willReturn($this->orderFixture('ORDERED'));
        $repo->method('getItems')->willReturn($items);
        $repo->method('updateItem')->willReturn(true);
        $repo->method('updateStatus')->willReturn(true);
        $repo->method('addStatusHistory');
        $repo->method('recalculateTotals');

        /** @var StockService&MockObject $stock */
        $stock = $this->createMock(StockService::class);
        $stock->method('incrementQuantity')->willReturn(true);

        $service = $this->makeService($repo, $stock);

        $result = $service->receiveItems(10, [
            ['item_id' => 1, 'quantity' => 4],
            ['item_id' => 2, 'quantity' => 1],
        ]);

        $this->assertSame(2, $result['received_count']);
        $this->assertTrue($result['all_received']);
    }

    public function testReceiveItemsCallsStockServiceForEachReceivedItem(): void
    {
        $items = [
            ['id' => 1, 'order_id' => 10, 'part_code' => 'PART-A', 'quantity' => 2, 'received_quantity' => 0, 'is_received' => false],
            ['id' => 2, 'order_id' => 10, 'part_code' => 'PART-B', 'quantity' => 3, 'received_quantity' => 0, 'is_received' => false],
        ];

        /** @var OrderRepositoryInterface&MockObject $repo */
        $repo = $this->createMock(OrderRepositoryInterface::class);
        $repo->method('findById')->willReturn($this->orderFixture('ORDERED'));
        $repo->method('getItems')->willReturn($items);
        $repo->method('updateItem')->willReturn(true);
        $repo->method('updateStatus')->willReturn(true);
        $repo->method('addStatusHistory');
        $repo->method('recalculateTotals');

        /** @var StockService&MockObject $stock */
        $stock = $this->createMock(StockService::class);

        // Verwacht exact 2 aanroepen: één per ontvangen item
        $stock->expects($this->exactly(2))
              ->method('incrementQuantity')
              ->willReturn(true);

        $service = $this->makeService($repo, $stock);
        $service->receiveItems(10, [
            ['item_id' => 1, 'quantity' => 2],
            ['item_id' => 2, 'quantity' => 3],
        ]);

        // Assertions worden door expects() afgedwongen — voeg een expliciete toe
        $this->addToAssertionCount(1); // StockService::incrementQuantity twee keer aangeroepen
    }

    public function testReceiveItemsTriggersWorkorderStatusChangeWhenAllReceived(): void
    {
        $items = [
            ['id' => 1, 'order_id' => 10, 'part_code' => 'BOLT-M8', 'quantity' => 10, 'received_quantity' => 0, 'is_received' => false],
        ];

        /** @var OrderRepositoryInterface&MockObject $repo */
        $repo = $this->createMock(OrderRepositoryInterface::class);
        // workorder_id = 5 → moet statuswissel triggeren
        $repo->method('findById')->willReturn($this->orderFixture('ORDERED', 5));
        $repo->method('getItems')->willReturn($items);
        $repo->method('updateItem')->willReturn(true);
        $repo->method('updateStatus')->willReturn(true);
        $repo->method('addStatusHistory');
        $repo->method('recalculateTotals');

        /** @var StockService&MockObject $stock */
        $stock = $this->createMock(StockService::class);
        $stock->method('incrementQuantity')->willReturn(true);

        /** @var WorkorderStatusService&MockObject $wos */
        $wos = $this->createMock(WorkorderStatusService::class);
        $wos->expects($this->once())
            ->method('change')
            ->with(5, 'IN_PROGRESS', $this->anything(), $this->anything())
            ->willReturn(['success' => true]);

        $service = $this->makeService($repo, $stock, $wos);
        $result  = $service->receiveItems(10, [['item_id' => 1, 'quantity' => 10]]);

        $this->assertTrue($result['workorder_updated']);
    }

    public function testReceiveItemsDoesNotTriggerWorkorderWhenNoWorkorderLinked(): void
    {
        $items = [
            ['id' => 1, 'order_id' => 10, 'part_code' => 'MISC', 'quantity' => 1, 'received_quantity' => 0, 'is_received' => false],
        ];

        /** @var OrderRepositoryInterface&MockObject $repo */
        $repo = $this->createMock(OrderRepositoryInterface::class);
        $repo->method('findById')->willReturn($this->orderFixture('ORDERED', null)); // geen workorder
        $repo->method('getItems')->willReturn($items);
        $repo->method('updateItem')->willReturn(true);
        $repo->method('updateStatus')->willReturn(true);
        $repo->method('addStatusHistory');
        $repo->method('recalculateTotals');

        /** @var StockService&MockObject $stock */
        $stock = $this->createMock(StockService::class);
        $stock->method('incrementQuantity')->willReturn(true);

        /** @var WorkorderStatusService&MockObject $wos */
        $wos = $this->createMock(WorkorderStatusService::class);
        $wos->expects($this->never())->method('change');

        $service = $this->makeService($repo, $stock, $wos);
        $result  = $service->receiveItems(10, [['item_id' => 1, 'quantity' => 1]]);

        $this->assertFalse($result['workorder_updated']);
    }

    public function testReceiveItemsDoesNotTriggerWorkorderWhenPartiallyReceived(): void
    {
        $items = [
            ['id' => 1, 'order_id' => 10, 'part_code' => 'P1', 'quantity' => 5, 'received_quantity' => 0, 'is_received' => false],
            ['id' => 2, 'order_id' => 10, 'part_code' => 'P2', 'quantity' => 3, 'received_quantity' => 0, 'is_received' => false],
        ];

        /** @var OrderRepositoryInterface&MockObject $repo */
        $repo = $this->createMock(OrderRepositoryInterface::class);
        $repo->method('findById')->willReturn($this->orderFixture('ORDERED', 8));
        $repo->method('getItems')->willReturn($items);
        $repo->method('updateItem')->willReturn(true);
        $repo->method('updateStatus')->willReturn(true);
        $repo->method('addStatusHistory');
        $repo->method('recalculateTotals');

        /** @var StockService&MockObject $stock */
        $stock = $this->createMock(StockService::class);
        $stock->method('incrementQuantity')->willReturn(true);

        /** @var WorkorderStatusService&MockObject $wos */
        $wos = $this->createMock(WorkorderStatusService::class);
        $wos->expects($this->never())->method('change');

        $service = $this->makeService($repo, $stock, $wos);

        // Ontvang alleen item 1 — item 2 blijft open
        $result = $service->receiveItems(10, [['item_id' => 1, 'quantity' => 5]]);

        $this->assertFalse($result['all_received']);
        $this->assertFalse($result['workorder_updated']);
    }

    // =========================================================================
    // C) Bestaande OrderService logica
    // =========================================================================

    public function testUpdateOrderStatusThrowsForInvalidTransition(): void
    {
        /** @var OrderRepositoryInterface&MockObject $repo */
        $repo = $this->createMock(OrderRepositoryInterface::class);
        $repo->method('findById')->willReturn($this->orderFixture('CONCEPT'));

        $service = $this->makeService($repo);

        $this->expectException(ValidationException::class);
        // CONCEPT → COMPLETED is niet toegestaan (CONCEPT mag naar ORDERED/DELIVERED/CANCELLED, niet naar COMPLETED)
        $service->updateOrderStatus(10, 'COMPLETED');
    }

    public function testUpdateOrderStatusThrowsResourceNotFoundForMissingOrder(): void
    {
        /** @var OrderRepositoryInterface&MockObject $repo */
        $repo = $this->createMock(OrderRepositoryInterface::class);
        $repo->method('findById')->willReturn(null);

        $service = $this->makeService($repo);

        $this->expectException(ResourceNotFoundException::class);
        $service->updateOrderStatus(999, 'ORDERED');
    }

    public function testDeleteOrderThrowsValidationExceptionForNonConceptStatus(): void
    {
        /** @var OrderRepositoryInterface&MockObject $repo */
        $repo = $this->createMock(OrderRepositoryInterface::class);
        $repo->method('findById')->willReturn($this->orderFixture('ORDERED'));

        $service = $this->makeService($repo);

        $this->expectException(ValidationException::class);
        $service->deleteOrder(10);
    }
}
