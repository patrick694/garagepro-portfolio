<?php

declare(strict_types=1);

namespace GaragePro\Tests\Unit;

use GaragePro\Controllers\GarageRegisterController;
use GaragePro\Exceptions\ValidationException;
use GaragePro\Repositories\Implementations\MySQLStockRepository;
use GaragePro\Services\SupplierService;
use PHPUnit\Framework\TestCase;

/**
 * Bevindingen uit de end-to-end simulatie (tools/simulate_workflow.py):
 * - garageregister gaf 500 bij een tekstuele code i.p.v. 422;
 * - leverancier met bestellingen verwijderen gaf 500 (FK) i.p.v. 422;
 * - voorraadontvangst telde de delta dubbel in quantity_in_stock.
 */
class SimulationFindingsTest extends TestCase
{
    public function testGarageRegisterRejectsTextCode(): void
    {
        $errors = GarageRegisterController::validateEntry([
            'date_in' => '2026-12-18',
            'license_plate' => '1-SIM-285',
            'chassis_number' => 'WVWZZZ1KZAW000101',
            'code' => 'SIM',
        ], true);
        self::assertArrayHasKey('code', $errors);
    }

    public function testGarageRegisterAcceptsValidEntry(): void
    {
        $errors = GarageRegisterController::validateEntry([
            'date_in' => '2026-12-18',
            'date_out' => '2026-12-18',
            'license_plate' => '1-SIM-285',
            'chassis_number' => 'WVWZZZ1KZAW000101',
            'vat_number_contractor' => 'BE0855919684',
            'code' => 1,
            'invoice_number' => 'FACT-2026-0151',
            'description' => 'Simulatie',
        ], true);
        self::assertSame([], $errors);
    }

    public function testGarageRegisterRequiresCoreFieldsOnCreate(): void
    {
        $errors = GarageRegisterController::validateEntry([], true);
        foreach (['date_in', 'license_plate', 'chassis_number', 'code'] as $field) {
            self::assertArrayHasKey($field, $errors);
        }
        self::assertSame([], GarageRegisterController::validateEntry([], false));
    }

    public function testGarageRegisterRejectsBadDatesAndLengths(): void
    {
        $errors = GarageRegisterController::validateEntry([
            'date_in' => '18-12-2026',
            'date_out' => '2026-02-30',
            'license_plate' => 'TE-LANGE-NUMMERPLAAT-X',
            'chassis_number' => 'X',
            'code' => 999,
        ], true);
        self::assertArrayHasKey('date_in', $errors);
        self::assertArrayHasKey('date_out', $errors);
        self::assertArrayHasKey('license_plate', $errors);
        self::assertArrayHasKey('code', $errors);

        $errors = GarageRegisterController::validateEntry([
            'date_in' => '2026-12-18',
            'date_out' => '2026-12-17',
            'license_plate' => '1-ABC-123',
            'chassis_number' => 'X',
            'code' => 1,
        ], true);
        self::assertArrayHasKey('date_out', $errors);
    }

    public function testSupplierWithOrdersIsNotDeletable(): void
    {
        SupplierService::assertDeletable(0);
        $this->expectException(ValidationException::class);
        SupplierService::assertDeletable(1);
    }

    public function testStockQuantitySqlDoesNotDoubleCount(): void
    {
        $sql = MySQLStockRepository::UPDATE_QUANTITY_SQL;
        // MySQL evalueert SET van links naar rechts: quantity_in_stock
        // moet vanaf zichzelf ophogen, niet vanaf de nieuwe quantity.
        self::assertStringContainsString('quantity = quantity + ?', $sql);
        self::assertStringContainsString('quantity_in_stock = quantity_in_stock + ?', $sql);
        self::assertStringNotContainsString('quantity_in_stock = quantity + ?', $sql);
    }
}
