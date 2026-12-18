<?php

declare(strict_types=1);

namespace GaragePro\Tests\Unit\Services;

use GaragePro\Services\ImportParserService;
use PHPUnit\Framework\TestCase;

/**
 * Inkomende-factuurparser: een realistische Belgische factuurlayout
 * moet nummer, datums en bedragen juist opleveren. Regressie: eerder
 * gaf 'Factuurnummer' het nummer 'ummer', werd de excl.-regel als
 * eindtotaal genomen en kwam het BTW-bedrag uit het BTW-nummer.
 */
class ImportParserServiceTest extends TestCase
{
    public function testBelgianInvoiceLayout(): void
    {
        $text = implode("\n", [
            'Factuurnummer: F-2026-0101',
            'Factuurdatum: 05/01/2026',
            'Vervaldag: 04/02/2026',
            'BTW-nummer: BE 0123.456.789',
            'Totaal excl. BTW: 1.020,00',
            'BTW 21%: 214,20',
            'Totaal incl. BTW: 1.234,20',
            'IBAN: BE68 5390 0754 7034',
            'Mededeling +++123/4567/89012+++',
            'Kenteken 1-ABC-123 VIN WVWZZZ1KZAW000001',
        ]);
        $data = (new ImportParserService())->extractInvoiceData($text);

        self::assertSame('F-2026-0101', $data['invoice_number']);
        self::assertSame('2026-01-05', $data['issue_date']);
        self::assertSame('2026-02-04', $data['due_date']);
        self::assertSame(['BE0123456789'], $data['vat_numbers']);
        self::assertSame(1020.0, $data['subtotal']);
        self::assertSame(214.2, $data['vat_amount']);
        self::assertSame(1234.2, $data['total_amount']);
        self::assertSame('BE68539007547034', $data['iban']);
        self::assertSame('+++123/4567/89012+++', $data['structured_reference']);
        self::assertSame('1-ABC-123', $data['license_plate']);
        self::assertSame('WVWZZZ1KZAW000001', $data['vin']);
    }

    public function testAlternativeLabelsAndShortYear(): void
    {
        $parser = new ImportParserService();

        $data = $parser->extractInvoiceData(implode("\n", [
            'Factuur nr. 2026/0042',
            'Datum: 5/1/26',
            'Subtotaal: 100,00',
            'BTW: 21,00',
            'Totaal te betalen: EUR 121,00',
        ]));
        self::assertSame('2026/0042', $data['invoice_number']);
        self::assertSame('2026-01-05', $data['issue_date']);
        self::assertSame(100.0, $data['subtotal']);
        self::assertSame(21.0, $data['vat_amount']);
        self::assertSame(121.0, $data['total_amount']);

        $en = $parser->extractInvoiceData(
            "Invoice number: INV-99\nTotal: 121.00\nVAT (21%): 21.00"
        );
        self::assertSame('INV-99', $en['invoice_number']);
        self::assertSame(121.0, $en['total_amount']);
        self::assertSame(21.0, $en['vat_amount']);
    }

    public function testNoInventedAmounts(): void
    {
        $parser = new ImportParserService();

        // Alleen excl./incl.-regels: geen BTW-bedrag verzinnen uit die regels.
        $data = $parser->extractInvoiceData(
            "Totaal excl. BTW: 100,00\nTotaal incl. BTW: 121,00"
        );
        self::assertSame(100.0, $data['subtotal']);
        self::assertSame(121.0, $data['total_amount']);
        self::assertArrayNotHasKey('vat_amount', $data);

        // BTW-nummer alleen is geen BTW-bedrag; rommel geeft niets.
        $data = $parser->extractInvoiceData("BTW-nummer BE0123456789\nTotaal: 50,00");
        self::assertArrayNotHasKey('vat_amount', $data);
        self::assertSame([], $parser->extractInvoiceData('alleen maar tekst'));
    }

    public function testParseHtmlAndUnsupportedExtension(): void
    {
        $parser = new ImportParserService();
        $path = (string) tempnam(sys_get_temp_dir(), 'gp_html_');
        file_put_contents(
            $path,
            '<html><body><p>Factuurnummer: F-1</p>'
            . '<p>Totaal: &euro; 121,00</p></body></html>'
        );
        try {
            $data = $parser->parseByExtension($path, 'html');
            self::assertSame('html', $data['type']);
            self::assertSame('F-1', $data['invoice_number']);
            self::assertSame(121.0, $data['total_amount']);
        } finally {
            unlink($path);
        }

        $error = $parser->parseByExtension($path, 'docx');
        self::assertArrayHasKey('error', $error);
    }

    public function testParseUblXmlSkipsZeroLines(): void
    {
        $xml = '<?xml version="1.0" encoding="UTF-8"?>'
            . '<Invoice xmlns="urn:oasis:names:specification:ubl:schema:xsd:Invoice-2"'
            . ' xmlns:cac="urn:oasis:names:specification:ubl:schema:xsd:'
            . 'CommonAggregateComponents-2"'
            . ' xmlns:cbc="urn:oasis:names:specification:ubl:schema:xsd:'
            . 'CommonBasicComponents-2">'
            . '<cbc:ID>UBL-2026-7</cbc:ID>'
            . '<cbc:IssueDate>2026-01-05</cbc:IssueDate>'
            . '<cbc:DueDate>2026-02-04</cbc:DueDate>'
            . '<cbc:DocumentCurrencyCode>EUR</cbc:DocumentCurrencyCode>'
            . '<cac:AccountingSupplierParty><cac:Party>'
            . '<cac:PartyName><cbc:Name>Onderdelen BV</cbc:Name></cac:PartyName>'
            . '<cac:PartyTaxScheme><cbc:CompanyID>BE0123456789</cbc:CompanyID>'
            . '</cac:PartyTaxScheme></cac:Party></cac:AccountingSupplierParty>'
            . '<cac:TaxTotal><cbc:TaxAmount>21.00</cbc:TaxAmount></cac:TaxTotal>'
            . '<cac:LegalMonetaryTotal>'
            . '<cbc:LineExtensionAmount>100.00</cbc:LineExtensionAmount>'
            . '<cbc:PayableAmount>121.00</cbc:PayableAmount>'
            . '</cac:LegalMonetaryTotal>'
            . '<cac:InvoiceLine><cbc:ID>1</cbc:ID>'
            . '<cbc:InvoicedQuantity>2</cbc:InvoicedQuantity>'
            . '<cbc:LineExtensionAmount>100.00</cbc:LineExtensionAmount>'
            . '<cac:Item><cbc:Name>Remblokken</cbc:Name></cac:Item>'
            . '<cac:Price><cbc:PriceAmount>50.00</cbc:PriceAmount></cac:Price>'
            . '</cac:InvoiceLine>'
            . '<cac:InvoiceLine><cbc:ID>2</cbc:ID>'
            . '<cbc:LineExtensionAmount>0.00</cbc:LineExtensionAmount>'
            . '<cac:Item><cbc:Name>Gratis controle</cbc:Name></cac:Item>'
            . '</cac:InvoiceLine>'
            . '</Invoice>';
        $path = (string) tempnam(sys_get_temp_dir(), 'gp_ubl_');
        file_put_contents($path, $xml);
        try {
            $data = (new ImportParserService())->parseByExtension($path, 'xml');
        } finally {
            unlink($path);
        }

        self::assertSame('xml_ubl', $data['type']);
        self::assertSame('UBL-2026-7', $data['invoice_number']);
        self::assertSame('Onderdelen BV', $data['supplier']['name']);
        self::assertSame('121.00', $data['amounts']['total']);
        self::assertCount(1, $data['lines']);
        self::assertSame('Remblokken', $data['lines'][0]['description']);
        self::assertSame(100.0, $data['lines'][0]['amount']);
    }
}
