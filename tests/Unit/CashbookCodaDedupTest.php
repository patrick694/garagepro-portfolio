<?php

declare(strict_types=1);

namespace GaragePro\Tests\Unit;

use GaragePro\Services\CodaService;
use PHPUnit\Framework\TestCase;

/**
 * Kasboek/CODA-dubbelboeking: handmatig betaald + CODA-match mag
 * dezelfde ontvangst nooit twee keer boeken.
 */
class CashbookCodaDedupTest extends TestCase
{
    /** @return array<int, array<string, mixed>> */
    private function manualEntry(float $amount = 121.0, int $id = 7): array
    {
        return [[
            'id' => $id,
            'type' => 'in',
            'amount' => $amount,
            'category' => 'factuur_betaling',
            'deleted_at' => null,
        ]];
    }

    public function testExactManualEntryIsLinkedInsteadOfDoubleBooked(): void
    {
        self::assertSame(7, CodaService::selectManualCashbookEntry($this->manualEntry(), 121.0, []));
        // Cent-afronding in decimal-kolommen mag de match niet breken.
        self::assertSame(7, CodaService::selectManualCashbookEntry($this->manualEntry(121.00), 120.995, []));
    }

    public function testPartialCodaPaymentDoesNotConsumeFullManualEntry(): void
    {
        // Deelbetaling via bank + volledige handmatige boeking zijn niet
        // aantoonbaar hetzelfde geld: apart boeken, niet koppelen.
        self::assertNull(CodaService::selectManualCashbookEntry($this->manualEntry(), 50.0, []));
        self::assertNull(CodaService::selectManualCashbookEntry($this->manualEntry(), 150.0, []));
    }

    public function testOneManualEntryCannotCoverTwoCodaTransactions(): void
    {
        // Al gekoppeld aan een eerdere transactie: tweede boekt apart.
        self::assertNull(CodaService::selectManualCashbookEntry($this->manualEntry(), 121.0, [7]));
    }

    public function testReversedOrDeletedManualEntryIsNotLinked(): void
    {
        $reversed = $this->manualEntry();
        $reversed[] = [
            'id' => 8, 'type' => 'uit', 'amount' => 121.0,
            'category' => 'factuur_betaling', 'deleted_at' => null,
        ];
        self::assertNull(CodaService::selectManualCashbookEntry($reversed, 121.0, []));

        $deleted = $this->manualEntry();
        $deleted[0]['deleted_at'] = '2026-12-18 12:00:00';
        self::assertNull(CodaService::selectManualCashbookEntry($deleted, 121.0, []));

        // Andere categorie / uitgaande transactie: nooit koppelen.
        $other = $this->manualEntry();
        $other[0]['category'] = 'bank_import';
        self::assertNull(CodaService::selectManualCashbookEntry($other, 121.0, []));
        self::assertNull(CodaService::selectManualCashbookEntry($this->manualEntry(), -121.0, []));
        self::assertNull(CodaService::selectManualCashbookEntry([], 121.0, []));
    }

    public function testRemainingBookingAmount(): void
    {
        // Niets geboekt: volledig bedrag.
        self::assertSame(121.0, CodaService::remainingBookingAmount(121.0, 0.0));
        // CODA-deelbetaling van 50 al binnen: alleen het restbedrag.
        self::assertSame(71.0, CodaService::remainingBookingAmount(121.0, 50.0));
        // Volledig of meer geboekt: niets extra (geen dubbelboeking).
        self::assertSame(0.0, CodaService::remainingBookingAmount(121.0, 121.0));
        self::assertSame(0.0, CodaService::remainingBookingAmount(121.0, 150.0));
        self::assertSame(0.0, CodaService::remainingBookingAmount(0.0, 0.0));
    }

    public function testReconcileLinksAndUnreconcileKeepsManualEntry(): void
    {
        $code = (string) file_get_contents(dirname(__DIR__, 2) . '/src/Services/CodaService.php');
        self::assertStringContainsString(
            '$entryId = $this->findManualCashbookEntry($tx) ?? $this->createCashbookEntry($tx);',
            $code
        );
        // Ontkoppelen van een handmatige boeking: geen tegenboeking.
        self::assertStringContainsString("=== 'factuur_betaling'", $code);
        self::assertStringContainsString('if (!$manualLinked)', $code);
        // Status-herberekening telt handmatige boekingen mee
        // (GP-040: in PaymentBookingService::recalculate).
        $booking = (string) file_get_contents(
            dirname(__DIR__, 2) . '/src/Services/PaymentBookingService.php'
        );
        self::assertStringContainsString(
            'cashbook_entry_id IS NOT NULL AND is_reconciled = 1',
            $booking
        );
    }

    public function testManualPaidBooksOnlyRemainder(): void
    {
        $code = (string) file_get_contents(
            dirname(__DIR__, 2) . '/src/Controllers/InvoiceController.php'
        );
        // GP-040: restbedrag-boeking in PaymentBookingService.
        self::assertStringContainsString('PaymentBookingService::bookPaidRemaining', $code);
        $booking = (string) file_get_contents(
            dirname(__DIR__, 2) . '/src/Services/PaymentBookingService.php'
        );
        self::assertStringContainsString('CodaService::remainingBookingAmount', $booking);
        self::assertStringContainsString('$remaining,', $booking);
    }

    public function testMigrationV36UniqueIndexEverywhere(): void
    {
        $base = dirname(__DIR__, 2);
        $migration = (string) file_get_contents($base . '/database/migration_v36_coda_cashbook_unique.sql');
        self::assertStringContainsString('uq_coda_cashbook_entry', $migration);
        $init = (string) file_get_contents($base . '/database/docker_init.sql');
        self::assertStringContainsString('UNIQUE KEY `uq_coda_cashbook_entry`', $init);
        self::assertStringContainsString("('migration_v36_coda_cashbook_unique.sql')", $init);
        $runner = (string) file_get_contents($base . '/src/Core/MigrationRunner.php');
        self::assertStringContainsString('migration_v36_coda_cashbook_unique.sql', $runner);
    }
}
