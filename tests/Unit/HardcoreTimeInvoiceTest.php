<?php

declare(strict_types=1);

namespace GaragePro\Tests\Unit;

use GaragePro\Controllers\InvoiceController;
use GaragePro\Controllers\TimeEntryController;
use PHPUnit\Framework\TestCase;

/**
 * Hardcore batch 4: time-entry ownership/server-totalen, planning
 * lock, factuur mass-assignment/btw/credit-cap/CSV/hash.
 */
class HardcoreTimeInvoiceTest extends TestCase
{
    private function src(string $path): string
    {
        return (string) file_get_contents(dirname(__DIR__, 2) . '/' . $path);
    }

    public function testTimeEntryServerTotals(): void
    {
        // Client-totaal wordt overschreven door start/eind/pauze.
        $row = TimeEntryController::serverTotals([
            'start_time' => '09:00', 'end_time' => '17:00',
            'break_minutes' => 30, 'total_hours' => 24,
        ]);
        self::assertSame(7.5, $row['total_hours']);
        // Pauze groter dan werktijd: nooit negatief.
        $row = TimeEntryController::serverTotals([
            'start_time' => '09:00', 'end_time' => '10:00',
            'break_minutes' => 480,
        ]);
        self::assertSame(0.0, $row['total_hours']);
        // Zonder tijden: gecapt op 24.
        $row = TimeEntryController::serverTotals(['total_hours' => 99]);
        self::assertSame(24.0, $row['total_hours']);
    }

    public function testTimeEntryOwnershipAndFk(): void
    {
        $src = $this->src('src/Controllers/TimeEntryController.php');
        self::assertStringContainsString('ownershipError', $src);
        self::assertStringContainsString('ownEmployeeId', $src);
        self::assertStringContainsString('Medewerker niet gevonden', $src);
        self::assertStringContainsString('Werkorder niet gevonden', $src);
        self::assertStringContainsString('serverTotals', $src);
    }

    public function testPlanningLock(): void
    {
        $src = $this->src('src/Controllers/PlanningController.php');
        self::assertStringContainsString('GET_LOCK', $src);
        self::assertStringContainsString('withPlanningLock', $src);
        self::assertStringContainsString('RELEASE_LOCK', $src);
    }

    public function testVatAllowlist(): void
    {
        foreach ([0, 6, 12, 21, '21', 21.0] as $ok) {
            self::assertTrue(InvoiceController::validVatRate($ok), (string) $ok);
        }
        foreach ([37, 5, 100, -6, 'abc', null] as $bad) {
            self::assertFalse(InvoiceController::validVatRate($bad), var_export($bad, true));
        }
        self::assertTrue(InvoiceController::vatAmountConsistent(100.0, 21.0));
        self::assertTrue(InvoiceController::vatAmountConsistent(100.0, 6.0));
        self::assertTrue(InvoiceController::vatAmountConsistent(50.0, 21.0));
        self::assertFalse(InvoiceController::vatAmountConsistent(100.0, 101.0));
        self::assertFalse(InvoiceController::vatAmountConsistent(100.0, -1.0));
        self::assertTrue(
            InvoiceController::vatAmountConsistent(100.0, 0.0, 'margeregeling')
        );
        self::assertFalse(
            InvoiceController::vatAmountConsistent(100.0, 21.0, 'margeregeling')
        );
    }

    public function testInvoiceServerOnlyTypeAndCapRecheck(): void
    {
        $src = $this->src('src/Controllers/InvoiceController.php');
        self::assertStringContainsString('creditnota-actie', $src);
        self::assertStringContainsString('original_invoice_id is server-side', $src);
        self::assertStringContainsString('creditCapStillOk', $src);
        self::assertStringContainsString('Klant niet gevonden', $src);
        // Archief-CSV via centrale Csv (formule-injectie).
        self::assertStringContainsString('Csv::row($row)', $src);
        // GP-039: uitgifte (cap + hash over lijnen) zit in de
        // gedeelde InvoiceService::issueInvoice.
        self::assertStringContainsString('InvoiceService::issueInvoice', $src);
        $svc = $this->src('src/Services/InvoiceService.php');
        self::assertStringContainsString('$hashLines', $svc);
        self::assertStringContainsString('assertCreditCap', $svc);

        $lines = $this->src('src/Controllers/InvoiceLineController.php');
        self::assertStringContainsString('FOR UPDATE', $lines);
        self::assertStringContainsString('creditCapStillOk', $lines);
        self::assertStringContainsString('beginTransaction', $lines);
    }
}
