<?php

declare(strict_types=1);

namespace GaragePro\Tests\Unit\Services;

use GaragePro\Services\ReportingService;
use PHPUnit\Framework\TestCase;

/**
 * ReportingServiceTest
 *
 * Alle tests draaien zonder DB-verbinding:
 *   - fetchRows() wordt overschreven via anonieme subklasse
 *   - exportToCSV() test I/O zonder externe afhankelijkheden
 */
class ReportingServiceTest extends TestCase
{
    // =========================================================================
    // Helpers
    // =========================================================================

    /**
     * Stub DB-rij die een volledige maand vertegenwoordigt.
     * Waarden zijn bewust simpele getallen zodat berekeningen te verifiëren zijn.
     */
    private function stubRow(string $maand = '2026-01-01', string $maandLabel = '2026-01'): array
    {
        return [
            'maand'                 => $maand,
            'maand_label'           => $maandLabel,
            'aantal_facturen'       => '5',
            'omzet_ex_btw'          => '1000.00',
            'btw_bedrag'            => '210.00',
            'omzet_incl_btw'        => '1210.00',
            'avg_doorlooptijd_uren' => '48.5',
            'totaal_gewerkte_uren'  => '120.50',
        ];
    }

    /**
     * Maak een ReportingService die fetchRows() vervangt met $rows-stub.
     */
    private function makeService(array $rows): ReportingService
    {
        return new class ($rows) extends ReportingService {
            private array $stubRows;

            public function __construct(array $rows)
            {
                $this->stubRows = $rows;
            }

            protected function fetchRows(string $sql, array $params = []): array
            {
                return $this->stubRows;
            }
        };
    }

    // =========================================================================
    // getMonthlyFinancialSummary — typed output
    // =========================================================================

    public function testReturnsEmptyArrayWhenNoData(): void
    {
        $service = $this->makeService([]);
        $result  = $service->getMonthlyFinancialSummary(1, 2026);

        $this->assertIsArray($result);
        $this->assertCount(0, $result);
    }

    public function testReturnsOneRowWithStubData(): void
    {
        $service = $this->makeService([$this->stubRow()]);
        $result  = $service->getMonthlyFinancialSummary(1, 2026);

        $this->assertCount(1, $result);
    }

    public function testAantalFacturenIsCastToInt(): void
    {
        $service = $this->makeService([$this->stubRow()]);
        $result  = $service->getMonthlyFinancialSummary(1, 2026);

        $this->assertSame(5, $result[0]['aantal_facturen']);
        $this->assertIsInt($result[0]['aantal_facturen']);
    }

    public function testOmzetExBtwIsFormattedString(): void
    {
        $service = $this->makeService([$this->stubRow()]);
        $result  = $service->getMonthlyFinancialSummary(1, 2026);

        $this->assertSame('1000.00', $result[0]['omzet_ex_btw']);
    }

    public function testBtwBedragIsFormattedString(): void
    {
        $service = $this->makeService([$this->stubRow()]);
        $result  = $service->getMonthlyFinancialSummary(1, 2026);

        $this->assertSame('210.00', $result[0]['btw_bedrag']);
    }

    public function testOmzetInclBtwIsFormattedString(): void
    {
        $service = $this->makeService([$this->stubRow()]);
        $result  = $service->getMonthlyFinancialSummary(1, 2026);

        $this->assertSame('1210.00', $result[0]['omzet_incl_btw']);
    }

    public function testAvgDoorlooptijdIsFormattedWithOneDecimal(): void
    {
        $service = $this->makeService([$this->stubRow()]);
        $result  = $service->getMonthlyFinancialSummary(1, 2026);

        $this->assertSame('48.5', $result[0]['avg_doorlooptijd_uren']);
    }

    public function testAvgDoorlooptijdIsNullWhenDbReturnsNull(): void
    {
        $row = $this->stubRow();
        $row['avg_doorlooptijd_uren'] = null;

        $service = $this->makeService([$row]);
        $result  = $service->getMonthlyFinancialSummary(1, 2026);

        $this->assertNull($result[0]['avg_doorlooptijd_uren']);
    }

    public function testTotaalGewerkteurenIsFormattedString(): void
    {
        $service = $this->makeService([$this->stubRow()]);
        $result  = $service->getMonthlyFinancialSummary(1, 2026);

        $this->assertSame('120.50', $result[0]['totaal_gewerkte_uren']);
    }

    public function testMaandLabelAndMaandArePassedThrough(): void
    {
        $service = $this->makeService([$this->stubRow('2026-02-01', '2026-02')]);
        $result  = $service->getMonthlyFinancialSummary(2, 2026);

        $this->assertSame('2026-02-01', $result[0]['maand']);
        $this->assertSame('2026-02', $result[0]['maand_label']);
    }

    public function testMultipleRowsAreAllNormalized(): void
    {
        $rows = [
            $this->stubRow('2026-01-01', '2026-01'),
            $this->stubRow('2026-02-01', '2026-02'),
        ];

        $service = $this->makeService($rows);
        $result  = $service->getMonthlyFinancialSummary();

        $this->assertCount(2, $result);
        $this->assertSame('2026-01-01', $result[0]['maand']);
        $this->assertSame('2026-02-01', $result[1]['maand']);
    }

    public function testNullMonthAndYearBothAccepted(): void
    {
        // Met null/null wordt de 12-maanden-query gebruikt (geen filter)
        $service = $this->makeService([$this->stubRow()]);
        $result  = $service->getMonthlyFinancialSummary(null, null);

        $this->assertCount(1, $result);
    }

    // =========================================================================
    // exportToCSV
    // =========================================================================

    public function testCsvContainsUtf8Bom(): void
    {
        $service = $this->makeService([]);
        $csv     = $service->exportToCSV([$this->normalizedRow()]);

        $this->assertStringStartsWith("\xEF\xBB\xBF", $csv);
    }

    public function testCsvContainsNederlandseKolommen(): void
    {
        $service = $this->makeService([]);
        $csv     = $service->exportToCSV([$this->normalizedRow()]);

        $this->assertStringContainsString('Maand', $csv);
        $this->assertStringContainsString('Aantal facturen', $csv);
        $this->assertStringContainsString('Omzet excl. BTW', $csv);
        $this->assertStringContainsString('BTW bedrag', $csv);
        $this->assertStringContainsString('Totaal gewerkte uren', $csv);
    }

    public function testCsvContainsDataValues(): void
    {
        $service = $this->makeService([]);
        $csv     = $service->exportToCSV([$this->normalizedRow()]);

        $this->assertStringContainsString('2026-01', $csv);
        $this->assertStringContainsString('1000.00', $csv);
        $this->assertStringContainsString('210.00', $csv);
    }

    public function testCsvWithEmptyDataReturnsBomOnly(): void
    {
        $service = $this->makeService([]);
        $csv     = $service->exportToCSV([]);

        // BOM + minstens de kop-rij maar data drukt geen rijen af
        $this->assertStringStartsWith("\xEF\xBB\xBF", $csv);
    }

    public function testCsvUsesPointkommaAsSeparator(): void
    {
        $service = $this->makeService([]);
        $csv     = $service->exportToCSV([$this->normalizedRow()]);

        // fputcsv met separator ';' zorgt ervoor dat het eerste veld wordt gevolgd door ;
        $this->assertStringContainsString(';', $csv);
    }

    public function testCsvNullDoorlooptijdExportsAsEmpty(): void
    {
        $row = $this->normalizedRow();
        $row['avg_doorlooptijd_uren'] = null;

        $service = $this->makeService([]);
        $csv     = $service->exportToCSV([$row]);

        // Null-veld moet als lege kolom terechtkomen, niet als 'null'
        $this->assertStringNotContainsString('"null"', $csv);
        $this->assertStringNotContainsString(';null;', $csv);
    }

    // =========================================================================
    // Private helpers
    // =========================================================================

    /**
     * Genormaliseerde rij zoals getMonthlyFinancialSummary() die terugeeft.
     */
    private function normalizedRow(): array
    {
        return [
            'maand'                 => '2026-01-01',
            'maand_label'           => '2026-01',
            'aantal_facturen'       => 5,
            'omzet_ex_btw'          => '1000.00',
            'btw_bedrag'            => '210.00',
            'omzet_incl_btw'        => '1210.00',
            'avg_doorlooptijd_uren' => '48.5',
            'totaal_gewerkte_uren'  => '120.50',
        ];
    }
}
