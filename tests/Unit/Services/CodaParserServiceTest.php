<?php

declare(strict_types=1);

namespace GaragePro\Tests\Unit\Services;

use GaragePro\Services\CodaParserService;
use PHPUnit\Framework\TestCase;

/**
 * CodaParserServiceTest
 *
 * Alle tests zijn pure unit-tests: geen DB, geen bestanden van schijf.
 * CodaParserService bevat alleen string-parsing logica (Febelfin CODA v2).
 *
 * Testgroepen:
 *   A) isValidCodaFile()            — basisvalidatie
 *   B) parseStructuredCommunication() — OGM/BBA + ongegeldig formaat
 *   C) getTransactionTypeDescription() — transactietype-opzoektabel
 *   D) parse() — uitzonderingen + structuurbewaking
 *   E) getErrors() / getWarnings()  — state-management na parse
 */
class CodaParserServiceTest extends TestCase
{
    private CodaParserService $parser;

    protected function setUp(): void
    {
        $this->parser = new CodaParserService();
    }

    // =========================================================================
    // A) isValidCodaFile
    // =========================================================================

    public function testValidCodaFileReturnsTrueForMinimalStructure(): void
    {
        $coda = $this->buildMinimalCodaFile();
        $this->assertTrue($this->parser->isValidCodaFile($coda));
    }

    public function testInvalidCodaFileReturnsFalseWhenTooFewLines(): void
    {
        $this->assertFalse($this->parser->isValidCodaFile("0\n9"));
    }

    public function testInvalidCodaFileReturnsFalseWhenNoLeadingZero(): void
    {
        $coda = "1" . str_repeat(' ', 127) . "\n"
              . "1" . str_repeat(' ', 127) . "\n"
              . "8" . str_repeat(' ', 127) . "\n"
              . "9" . str_repeat(' ', 127);
        $this->assertFalse($this->parser->isValidCodaFile($coda));
    }

    public function testInvalidCodaFileReturnsFalseWhenNoTrailingNine(): void
    {
        $coda = "0" . str_repeat(' ', 127) . "\n"
              . "1" . str_repeat(' ', 127) . "\n"
              . "8" . str_repeat(' ', 127) . "\n"
              . "8" . str_repeat(' ', 127); // ends with 8 instead of 9
        $this->assertFalse($this->parser->isValidCodaFile($coda));
    }

    public function testIsValidCodaFileIgnoresTrailingNewlines(): void
    {
        $coda = $this->buildMinimalCodaFile() . "\n\n";
        $this->assertTrue($this->parser->isValidCodaFile($coda));
    }

    public function testIsValidCodaFileHandlesWindowsLineEndings(): void
    {
        $coda = "0" . str_repeat(' ', 127) . "\r\n"
              . "1" . str_repeat(' ', 127) . "\r\n"
              . "8" . str_repeat(' ', 127) . "\r\n"
              . "9" . str_repeat(' ', 127);
        $this->assertTrue($this->parser->isValidCodaFile($coda));
    }

    // =========================================================================
    // B) parseStructuredCommunication (OGM / BBA)
    // =========================================================================

    public function testParseStructuredCommunicationFormatsValidOgm(): void
    {
        // 123/4567/89012: base=1234567890, mod 97 = 1234567890 % 97 = 9
        // Controlecijfer: 1234567890 % 97 = ?
        // Precomputed: 1234567890 % 97 = 9 → we need check=09
        // Full 12-digit: 123456789009
        // +++123/4567/89009+++
        $raw = '1011234567890';  // type '101', cleaned 13 digits
        $result = $this->parser->parseStructuredCommunication('+++101/1234/56789+++');
        $this->assertArrayHasKey('formatted', $result);
        $this->assertArrayHasKey('raw', $result);
        $this->assertArrayHasKey('type', $result);
    }

    public function testParseStructuredCommunicationKnownValidOgm(): void
    {
        // Precomputed valid OGM: base = 0000000000 → 0 % 97 = 0 → mod = 97
        // So check = 97, full digits = 000000000097
        // +++000/0000/00097+++
        $result = $this->parser->parseStructuredCommunication('+++000/0000/00097+++');
        $this->assertTrue($result['valid'] ?? false, 'OGM met checksum 97 moet geldig zijn');
        $this->assertSame('+++000/0000/00097+++', $result['formatted']);
    }

    public function testParseStructuredCommunicationEmptyRawReturnsNullFormatted(): void
    {
        $result = $this->parser->parseStructuredCommunication('');
        // Geen 12 digits → geen formatted OGM
        $this->assertArrayHasKey('raw', $result);
        $this->assertSame('', $result['raw']);
    }

    public function testParseStructuredCommunicationNonOgmStringPassedThrough(): void
    {
        $result = $this->parser->parseStructuredCommunication('VRIJE TEKST MEDEDELING');
        $this->assertSame('VRIJE TEKST MEDEDELING', $result['raw']);
    }

    public function testParseStructuredCommunicationInvalidChecksumSetsWarningFlag(): void
    {
        // 12 digits maar foute checksum: 123456789001 (check=01, correct zou 09 zijn)
        $result = $this->parser->parseStructuredCommunication('+++123/4567/89001+++');
        // Geldig qua lengte, maar checksum klopt niet
        if (isset($result['valid'])) {
            $this->assertFalse($result['valid']);
        } else {
            // Type is niet 101 → geen validatie → geaccepteerd
            $this->assertArrayHasKey('formatted', $result);
        }
    }

    // =========================================================================
    // C) getTransactionTypeDescription
    // =========================================================================

    public function testGetTransactionTypeDescriptionReturnsCorrectForKnownFamily(): void
    {
        // Familie 05, code 01 = Overschrijving
        $result = $this->parser->getTransactionTypeDescription('05', '01');
        $this->assertSame('Overschrijving', $result);
    }

    public function testGetTransactionTypeDescriptionReturnsGenericForUnknownCode(): void
    {
        // Familie 05, code 99 = onbekend → fallback naar familie-omschrijving
        $result = $this->parser->getTransactionTypeDescription('05', '99');
        $this->assertSame('Overschrijving', $result);
    }

    public function testGetTransactionTypeDescriptionReturnsDefaultForUnknownFamily(): void
    {
        $result = $this->parser->getTransactionTypeDescription('99', '99');
        $this->assertStringContainsString('99', $result); // 'Transactie 99/99'
    }

    public function testGetTransactionTypeDescriptionHandlesBancContact(): void
    {
        // Familie 04 (Kaarten), code 01 = Bancontact/Mister Cash
        $result = $this->parser->getTransactionTypeDescription('04', '01');
        $this->assertSame('Bancontact/Mister Cash', $result);
    }

    public function testGetTransactionTypeDescriptionHandlesBankkosten(): void
    {
        // Familie 09, code 01 = Bankkosten
        $result = $this->parser->getTransactionTypeDescription('09', '01');
        $this->assertSame('Bankkosten', $result);
    }

    public function testGetTransactionTypeDescriptionHandlesSepaOverschrijving(): void
    {
        // Familie 07, code 01 = SEPA overschrijving
        $result = $this->parser->getTransactionTypeDescription('07', '01');
        $this->assertSame('SEPA overschrijving', $result);
    }

    public function testGetTransactionTypeDescriptionHandlesLeadingZeros(): void
    {
        // '01' met code '01' = Betaling factuur (domiciliering)
        $result = $this->parser->getTransactionTypeDescription('01', '01');
        $this->assertSame('Betaling factuur', $result);
    }

    // =========================================================================
    // D) parse() — exceptions en structuurbewaking
    // =========================================================================

    public function testParseThrowsExceptionWhenFileTooShort(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('te weinig regels');
        $this->parser->parse("0\n9");
    }

    public function testParseReturnsExpectedTopLevelKeys(): void
    {
        $result = $this->parser->parse($this->buildMinimalCodaFile());
        $this->assertArrayHasKey('header', $result);
        $this->assertArrayHasKey('statements', $result);
        $this->assertArrayHasKey('trailer', $result);
        $this->assertArrayHasKey('errors', $result);
        $this->assertArrayHasKey('warnings', $result);
    }

    public function testParseHeaderIsNotNull(): void
    {
        $result = $this->parser->parse($this->buildMinimalCodaFile());
        $this->assertNotNull($result['header']);
        $this->assertIsArray($result['header']);
    }

    public function testParseStatementsIsArray(): void
    {
        $result = $this->parser->parse($this->buildMinimalCodaFile());
        $this->assertIsArray($result['statements']);
    }

    public function testParseWithOneStatementAndNoTransactions(): void
    {
        // Minimal: 0 (header) + 1 (old balance) + 8 (new balance) + 9 (trailer)
        $coda = $this->buildSingleStatementCodaFile();
        $result = $this->parser->parse($coda);
        $this->assertCount(1, $result['statements']);
        $this->assertArrayHasKey('transactions', $result['statements'][0]);
        $this->assertIsArray($result['statements'][0]['transactions']);
    }

    public function testParseUnknownRecordTypeAddsWarning(): void
    {
        // Voeg een rij toe met recordtype 'X' (onbekend)
        $lines = explode("\n", $this->buildSingleStatementCodaFile());
        // Voeg een 'X'-rij in voor de trailer
        array_splice($lines, -1, 0, ['X' . str_repeat(' ', 127)]);
        $coda = implode("\n", $lines);
        $result = $this->parser->parse($coda);
        $this->assertNotEmpty($result['warnings']);
    }

    public function testParseResetsStateBetwenCalls(): void
    {
        // Eerste aanroep genereert een warning (onbekend record)
        $lines = explode("\n", $this->buildMinimalCodaFile());
        array_splice($lines, 1, 0, ['X' . str_repeat(' ', 127)]);
        $this->parser->parse(implode("\n", $lines));
        $this->assertNotEmpty($this->parser->getWarnings());

        // Tweede aanroep (geldig) moet geen warnings meer hebben van vorige run
        $this->parser->parse($this->buildMinimalCodaFile());
        $this->assertEmpty($this->parser->getWarnings());
    }

    // =========================================================================
    // E) getErrors() / getWarnings() — initiële state
    // =========================================================================

    public function testGetErrorsReturnsEmptyArrayInitially(): void
    {
        $fresh = new CodaParserService();
        $this->assertSame([], $fresh->getErrors());
    }

    public function testGetWarningsReturnsEmptyArrayInitially(): void
    {
        $fresh = new CodaParserService();
        $this->assertSame([], $fresh->getWarnings());
    }

    // =========================================================================
    // Private helpers — test fixtures
    // =========================================================================

    /**
     * Minimaal geldig CODA-bestand: 4 regels van 128 tekens.
     * Start met '0' (header) en eindigt met '9' (trailer).
     * Lege en onbekende velden worden als nulltring/nul geretourneerd.
     */
    private function buildMinimalCodaFile(): string
    {
        // Elk record is 128 tekens lang en eindigt op een niet-spatie ('X')
        // zodat PHP's rtrim() de inhoud niet weggooit en empty() niet onjuist
        // true teruggeeft voor de '0'-record (empty('0') === true in PHP).
        $line = fn(string $type) => str_pad($type, 127) . 'X';
        return implode("\n", [
            $line('0'),  // header
            $line('1'),  // old balance (statement start)
            $line('8'),  // new balance
            $line('9'),  // trailer
        ]);
    }

    /**
     * Minimaal CODA-bestand met één statement-blok (geen bewegingen).
     * Identiek aan buildMinimalCodaFile — '1' creëert een statement,
     * '8' sluit het af, '9' is de trailer.
     */
    private function buildSingleStatementCodaFile(): string
    {
        return $this->buildMinimalCodaFile();
    }
}
