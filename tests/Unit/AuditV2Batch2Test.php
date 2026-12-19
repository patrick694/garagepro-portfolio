<?php

declare(strict_types=1);

namespace GaragePro\Tests\Unit;

use GaragePro\Controllers\InvoiceController;
use GaragePro\Controllers\WorkorderRevisionController;
use GaragePro\Exceptions\ValidationException;
use GaragePro\Services\OrderService;
use PHPUnit\Framework\TestCase;

class AuditV2Batch2Test extends TestCase
{
    // P1-3: revision-doelstatus server-side
    public function testRevisionRestoreStatus(): void
    {
        self::assertSame('OPEN', WorkorderRevisionController::restoreStatus('OPEN'));
        self::assertSame('IN_PROGRESS', WorkorderRevisionController::restoreStatus('IN_PROGRESS'));
        self::assertSame('WAITING_PARTS', WorkorderRevisionController::restoreStatus('WAITING_PARTS'));
        // Terminaal/onbekend/client-geforceerd valt terug, nooit INVOICED
        self::assertSame('IN_PROGRESS', WorkorderRevisionController::restoreStatus('INVOICED'));
        self::assertSame('IN_PROGRESS', WorkorderRevisionController::restoreStatus('CANCELLED'));
        self::assertSame('IN_PROGRESS', WorkorderRevisionController::restoreStatus(null));
    }

    // P1-6: server-totalen, client-totaal genegeerd
    public function testManualInvoiceTotalsWithoutLines(): void
    {
        $t = InvoiceController::computeManualTotals(null, 100.0, 21.0);
        self::assertSame(['subtotal' => 100.0, 'vat_amount' => 21.0, 'total' => 121.0], $t);
    }

    public function testManualInvoiceTotalsFromLines(): void
    {
        $t = InvoiceController::computeManualTotals([
            ['quantity' => 2, 'unit_price' => 50, 'vat_percentage' => 21],
            ['quantity' => 1, 'unit_price' => 10, 'vat_percentage' => 6],
        ], 999.0, 999.0);
        self::assertSame(110.0, $t['subtotal']);
        self::assertSame(21.6, $t['vat_amount']);
        self::assertSame(131.6, $t['total']);
    }

    // P1-8: order-update whitelist
    public function testOrderUpdateRejectsStatusTotalAndNumber(): void
    {
        foreach (['status', 'total_price', 'subtotal', 'order_number', 'delivered_at'] as $field) {
            try {
                OrderService::sanitizeOrderUpdate([$field => 'x']);
                self::fail("{$field} had geweigerd moeten worden");
            } catch (ValidationException) {
                self::addToAssertionCount(1);
            }
        }
        self::assertSame(
            ['notes' => 'ok', 'vat_percentage' => 21],
            OrderService::sanitizeOrderUpdate(['notes' => 'ok', 'vat_percentage' => 21])
        );
    }

    public function testOrderUpdateRejectsInvalidVat(): void
    {
        $this->expectException(ValidationException::class);
        OrderService::sanitizeOrderUpdate(['vat_percentage' => 150]);
    }

    // P1-8: item-whitelist, ontvangst server-side
    public function testOrderItemRejectsReceivedQuantity(): void
    {
        foreach (['received_quantity', 'is_received', 'order_id', 'id', 'workorder_line_id'] as $field) {
            try {
                OrderService::sanitizeOrderItem(['part_code' => 'X', $field => 1], true);
                self::fail("{$field} had geweigerd moeten worden");
            } catch (ValidationException) {
                self::addToAssertionCount(1);
            }
        }
        self::assertSame(
            ['part_code' => 'X', 'quantity' => 2],
            OrderService::sanitizeOrderItem(['part_code' => 'X', 'quantity' => 2], true)
        );
    }

    public function testOrderItemRequiresPartCodeAndPositiveQuantity(): void
    {
        try {
            OrderService::sanitizeOrderItem(['quantity' => 1], true);
            self::fail('part_code verplicht');
        } catch (ValidationException) {
            self::addToAssertionCount(1);
        }
        $this->expectException(ValidationException::class);
        OrderService::sanitizeOrderItem(['part_code' => 'X', 'quantity' => 0], true);
    }

    // P1-4/P1-9: bron-asserties voor guards die DB nodig hebben
    public function testRequireAuthFallbackDoesDbCheck(): void
    {
        $code = (string) file_get_contents(dirname(__DIR__, 2) . '/src/Core/Controller.php');
        // GP-053: DB-check zit in de gedeelde StaffAuthenticator.
        $auth = (string) file_get_contents(
            dirname(__DIR__, 2) . '/src/Core/StaffAuthenticator.php'
        );
        self::assertStringContainsString('StaffAuthenticator', $code);
        self::assertStringContainsString(
            'SELECT id, email, role, is_active, token_version, must_change_password',
            $auth
        );
        self::assertStringContainsString("!empty(\$payload['portal'])", $auth);
        $notif = (string) file_get_contents(
            dirname(__DIR__, 2) . '/src/Controllers/NotificationController.php'
        );
        // Cron/admin-check zit sinds batch 5 centraal in Controller
        self::assertStringContainsString('verifyCronOrAdmin()', $notif);
        self::assertStringContainsString("requireRole('admin')", $code);
    }

    public function testWorkorderLineFromStockNotClientSettable(): void
    {
        $code = (string) file_get_contents(
            dirname(__DIR__, 2) . '/src/Controllers/WorkorderLineController.php'
        );
        // allowedColumns-blok bevat geen from_stock meer
        self::assertMatchesRegularExpression(
            '/allowedColumns = \[[^\]]*\'stock_item_id\',\s*\];/s',
            $code
        );
        self::assertStringNotContainsString("'vat_percentage', 'from_stock'", $code);
    }
}
