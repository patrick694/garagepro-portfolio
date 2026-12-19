<?php

declare(strict_types=1);

namespace GaragePro\Tests\Unit;

use GaragePro\Controllers\InvoiceController;
use GaragePro\Services\BelgianInvoice;
use GaragePro\Services\CompanySettings;
use GaragePro\Services\Peppol\UblInvoiceBuilder;
use GaragePro\Validators\InvoiceValidator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * GP-066/GP-067 — Peppol UBL: buyer/order reference verplicht
 * (PEPPOL-EN16931-R003) en btw-regime afgedwongen tegen de lijnen
 * (verlegging gaf AE met 21%, marge categorie S, intracommunautair
 * AE in plaats van K). Pure logica, fictieve data.
 *
 * De officiële CEN/Peppol-Schematron + UBL-XSD draaien als CI-gate
 * (tools/peppol_schematron_gate.py); hier staan de gedragstests die
 * zonder netwerk draaien.
 */
class Gp066067PeppolTest extends TestCase
{
    /** @return array<string, mixed> */
    private function supplier(): array
    {
        return [
            'name' => 'Garage Demo BV',
            'street' => 'Voorbeeldstraat 1',
            'postal_code' => '9000',
            'city' => 'Gent',
            'country_code' => 'BE',
            'vat_number' => 'BE0123456749',
            'enterprise_number' => '0123456749',
            'iban' => 'BE68539007547034',
            'bic' => 'BBRUBEBB',
            'email' => 'info@garage-demo.example',
        ];
    }

    /** @return array<string, mixed> */
    private function customer(string $country = 'BE', string $vat = 'BE0987654394'): array
    {
        return [
            'name' => 'Bakkerij Voorbeeld BV',
            'street' => 'Demolaan 2',
            'postal_code' => '2000',
            'city' => 'Antwerpen',
            'country_code' => $country,
            'vat_number' => $vat,
            'enterprise_number' => $country === 'BE' ? '0987654394' : '',
            'email' => 'boekhouding@voorbeeld.example',
        ];
    }

    /** @return array<string, mixed> */
    private function invoice(string $regime = 'standaard', string $type = 'factuur'): array
    {
        return [
            'invoice_number' => 'F-2026-0101',
            'type' => $type,
            'issue_date' => '2026-12-18',
            'due_date' => '2027-01-17',
            'service_date' => '2026-12-17',
            'structured_reference' => BelgianInvoice::structuredReference(101),
            'vat_regime' => $regime,
            'buyer_reference' => 'KLANTREF-42',
            'purchase_order_reference' => '',
            'original_invoice_number' => $type === 'creditnota' ? 'F-2026-0100' : '',
        ];
    }

    /** @return array<int, array<string, mixed>> */
    private function lines(float $rate): array
    {
        return [[
            'description' => 'Dienst', 'quantity' => 1,
            'unit_price' => 100.0, 'vat_percentage' => $rate,
        ]];
    }

    // ── GP-067: regime x lijnen ─────────────────────────────────────

    public function testRegimeLineErrorsPerRegime(): void
    {
        foreach (['margeregeling', 'vrijgesteld', 'verlegging', 'intracommunautair'] as $regime) {
            self::assertSame([], BelgianInvoice::regimeLineErrors($this->lines(0), $regime), $regime);
            $errors = BelgianInvoice::regimeLineErrors($this->lines(21), $regime);
            self::assertNotSame([], $errors, $regime);
            self::assertStringContainsString('0%', $errors[0]);
            self::assertStringContainsString($regime, $errors[0]);
        }
        foreach ([0.0, 6.0, 12.0, 21.0] as $rate) {
            self::assertSame([], BelgianInvoice::regimeLineErrors($this->lines($rate), 'standaard'));
        }
        self::assertNotSame([], BelgianInvoice::regimeLineErrors($this->lines(19), 'standaard'));
        self::assertNotSame([], BelgianInvoice::regimeLineErrors($this->lines(0), 'onzin'));
    }

    public function testTaxCategoryAndExemptionCodePerRegime(): void
    {
        self::assertSame('S', BelgianInvoice::taxCategory(21, 'standaard'));
        self::assertSame('Z', BelgianInvoice::taxCategory(0, 'standaard'));
        self::assertSame('AE', BelgianInvoice::taxCategory(0, 'verlegging'));
        self::assertSame('K', BelgianInvoice::taxCategory(0, 'intracommunautair'));
        self::assertSame('E', BelgianInvoice::taxCategory(0, 'vrijgesteld'));
        self::assertSame('E', BelgianInvoice::taxCategory(0, 'margeregeling'));
        self::assertSame('VATEX-EU-AE', BelgianInvoice::exemptionReasonCode('verlegging'));
        self::assertSame('VATEX-EU-IC', BelgianInvoice::exemptionReasonCode('intracommunautair'));
        self::assertSame('VATEX-EU-F', BelgianInvoice::exemptionReasonCode('margeregeling'));
        self::assertNull(BelgianInvoice::exemptionReasonCode('standaard'));
    }

    public function testTaxBreakdownForcesZeroForNonStandardRegimes(): void
    {
        // Legacy-lijn 21% onder verlegging: breakdown mag geen AE 21%
        // met btw-bedrag tonen, ook als validatie omzeild werd.
        $breakdown = BelgianInvoice::taxBreakdown($this->lines(21), 'verlegging');
        self::assertCount(1, $breakdown);
        self::assertSame('AE', $breakdown[0]['category']);
        self::assertSame(0.0, $breakdown[0]['rate']);
        self::assertSame(100.0, $breakdown[0]['taxable']);
        self::assertSame(0.0, $breakdown[0]['vat']);
    }

    public function testTotalsFromLinesFollowRegime(): void
    {
        $totals = CompanySettings::totalsFromLines($this->lines(21), null, 'verlegging');
        self::assertSame(100.0, $totals['subtotal']);
        self::assertSame(0.0, $totals['vat_amount']);
        self::assertSame(100.0, $totals['total']);
        $manual = InvoiceController::computeManualTotals($this->lines(21), 0, 0, 'margeregeling');
        self::assertSame(0.0, $manual['vat_amount']);
        $standard = CompanySettings::totalsFromLines($this->lines(21));
        self::assertSame(21.0, $standard['vat_amount']);
    }

    public function testUblRejectsReverseChargeWith21PercentLine(): void
    {
        $builder = new UblInvoiceBuilder();
        $errors = $builder->validate(
            $this->invoice('verlegging'),
            $this->lines(21),
            $this->supplier(),
            $this->customer()
        );
        self::assertNotSame([], $errors);
        self::assertStringContainsString('verlegging', implode(' ', $errors));
        $this->expectException(\InvalidArgumentException::class);
        $builder->build($this->invoice('verlegging'), $this->lines(21), $this->supplier(), $this->customer());
    }

    #[DataProvider('regimeProvider')]
    public function testUblPerRegime(string $regime, string $category, ?string $code): void
    {
        $customer = $regime === 'intracommunautair'
            ? $this->customer('NL', 'NL123456782B90')
            : $this->customer();
        $xml = (new UblInvoiceBuilder())->build(
            $this->invoice($regime),
            $this->lines(0),
            $this->supplier(),
            $customer
        );
        self::assertStringContainsString("<cbc:ID>{$category}</cbc:ID>", $xml, $regime);
        self::assertStringContainsString('<cbc:Percent>0</cbc:Percent>', $xml, $regime);
        self::assertStringNotContainsString('<cbc:Percent>21</cbc:Percent>', $xml, $regime);
        self::assertStringContainsString(
            '<cbc:PayableAmount currencyID="EUR">100.00</cbc:PayableAmount>',
            $xml,
            $regime
        );
        self::assertStringContainsString(
            '<cbc:TaxAmount currencyID="EUR">0.00</cbc:TaxAmount>',
            $xml,
            $regime
        );
        if ($code !== null) {
            self::assertStringContainsString(
                "<cbc:TaxExemptionReasonCode>{$code}</cbc:TaxExemptionReasonCode>",
                $xml,
                $regime
            );
        }
        // Max één document-Note (PEPPOL-EN16931-R002).
        $doc = new \DOMDocument();
        $doc->loadXML($xml);
        $xpath = new \DOMXPath($doc);
        $xpath->registerNamespace('cbc', 'urn:oasis:names:specification:ubl:schema:xsd:CommonBasicComponents-2');
        $notes = $xpath->query('/*/cbc:Note');
        self::assertNotFalse($notes);
        self::assertLessThanOrEqual(1, $notes->length, $regime);
    }

    /** @return array<string, array{string, string, ?string}> */
    public static function regimeProvider(): array
    {
        return [
            'verlegging' => ['verlegging', 'AE', 'VATEX-EU-AE'],
            'intracommunautair' => ['intracommunautair', 'K', 'VATEX-EU-IC'],
            'vrijgesteld' => ['vrijgesteld', 'E', null],
            'margeregeling' => ['margeregeling', 'E', 'VATEX-EU-F'],
        ];
    }

    public function testUblIntraCommunityHasDeliveryAndDutchEndpoint(): void
    {
        $xml = (new UblInvoiceBuilder())->build(
            $this->invoice('intracommunautair'),
            $this->lines(0),
            $this->supplier(),
            $this->customer('NL', 'NL123456782B90')
        );
        self::assertStringContainsString('<cac:Delivery>', $xml);
        self::assertStringContainsString('<cbc:ActualDeliveryDate>2026-12-17</cbc:ActualDeliveryDate>', $xml);
        self::assertStringContainsString('<cbc:IdentificationCode>NL</cbc:IdentificationCode>', $xml);
        // NL btw-endpoint is EAS 9944, niet 9932 (dat is GB).
        self::assertStringContainsString('schemeID="9944">NL123456782B90<', $xml);
    }

    public function testUblIntraCommunityRejectsBelgianCustomerAndMissingDate(): void
    {
        $builder = new UblInvoiceBuilder();
        $errors = $builder->validate(
            $this->invoice('intracommunautair'),
            $this->lines(0),
            $this->supplier(),
            $this->customer()
        );
        self::assertStringContainsString('Belgische klant', implode(' ', $errors));

        $invoice = $this->invoice('intracommunautair');
        $invoice['service_date'] = '';
        $errors = $builder->validate(
            $invoice,
            $this->lines(0),
            $this->supplier(),
            $this->customer('NL', 'NL123456782B90')
        );
        self::assertStringContainsString('BR-IC-11', implode(' ', $errors));
    }

    #[DataProvider('standardRateProvider')]
    public function testUblStandardRates(float $rate, string $category, string $payable): void
    {
        $xml = (new UblInvoiceBuilder())->build(
            $this->invoice('standaard'),
            $this->lines($rate),
            $this->supplier(),
            $this->customer()
        );
        self::assertStringContainsString("<cbc:ID>{$category}</cbc:ID>", $xml);
        self::assertStringContainsString(
            "<cbc:PayableAmount currencyID=\"EUR\">{$payable}</cbc:PayableAmount>",
            $xml
        );
    }

    /** @return array<string, array{float, string, string}> */
    public static function standardRateProvider(): array
    {
        return [
            '21%' => [21.0, 'S', '121.00'],
            '12%' => [12.0, 'S', '112.00'],
            '6%' => [6.0, 'S', '106.00'],
            '0%' => [0.0, 'Z', '100.00'],
        ];
    }

    public function testValidateUpdateRejectsBadRegimeAndServiceDate(): void
    {
        $validator = new InvoiceValidator();
        self::assertFalse($validator->validateUpdate([
            'vat_regime' => 'onzin',
            'service_date' => 'geen-datum',
        ]));
        $errors = $validator->getErrors();
        self::assertArrayHasKey('vat_regime', $errors);
        self::assertArrayHasKey('service_date', $errors);
        self::assertTrue((new InvoiceValidator())->validateUpdate([
            'vat_regime' => 'verlegging',
            'service_date' => '2026-12-17',
        ]));
    }

    // ── GP-066: buyer/order reference (R003) ────────────────────────

    public function testUblRequiresBuyerOrOrderReference(): void
    {
        $builder = new UblInvoiceBuilder();
        $invoice = $this->invoice();
        $invoice['buyer_reference'] = '';
        $invoice['purchase_order_reference'] = '';
        $errors = $builder->validate($invoice, $this->lines(21), $this->supplier(), $this->customer());
        self::assertStringContainsString('PEPPOL-EN16931-R003', implode(' ', $errors));
        try {
            $builder->build($invoice, $this->lines(21), $this->supplier(), $this->customer());
            self::fail('build zonder referentie moet gooien');
        } catch (\InvalidArgumentException $e) {
            self::assertStringContainsString('R003', $e->getMessage());
        }
        // Alleen witruimte telt niet als referentie (R008).
        $invoice['buyer_reference'] = '   ';
        self::assertNotSame(
            [],
            $builder->validate($invoice, $this->lines(21), $this->supplier(), $this->customer())
        );
    }

    public function testUblBuyerReferenceAndOrderReference(): void
    {
        $builder = new UblInvoiceBuilder();
        $xml = $builder->build($this->invoice(), $this->lines(21), $this->supplier(), $this->customer());
        self::assertStringContainsString('<cbc:BuyerReference>KLANTREF-42</cbc:BuyerReference>', $xml);
        self::assertStringNotContainsString('<cac:OrderReference>', $xml);
        // Geen root-PaymentReference (bestaat niet in UBL 2.1, XSD-fataal);
        // de OGM staat als PaymentMeans/PaymentID.
        self::assertStringNotContainsString('PaymentReference', $xml);
        self::assertStringContainsString('<cbc:PaymentID>', $xml);

        $invoice = $this->invoice();
        $invoice['buyer_reference'] = '';
        $invoice['purchase_order_reference'] = 'PO-2026-7781';
        $xml = $builder->build($invoice, $this->lines(21), $this->supplier(), $this->customer());
        self::assertStringNotContainsString('<cbc:BuyerReference>', $xml);
        self::assertMatchesRegularExpression(
            '/<cac:OrderReference>\s*<cbc:ID>PO-2026-7781<\/cbc:ID>/',
            $xml
        );

        $invoice['buyer_reference'] = 'KLANTREF-42';
        $xml = $builder->build($invoice, $this->lines(21), $this->supplier(), $this->customer());
        self::assertStringContainsString('<cbc:BuyerReference>KLANTREF-42</cbc:BuyerReference>', $xml);
        self::assertStringContainsString('<cac:OrderReference>', $xml);
        // UBL-volgorde: BuyerReference vóór OrderReference vóór partijen.
        self::assertLessThan(strpos($xml, '<cac:OrderReference>'), strpos($xml, '<cbc:BuyerReference>'));
        self::assertLessThan(
            strpos($xml, '<cac:AccountingSupplierParty>'),
            strpos($xml, '<cac:OrderReference>')
        );
    }

    public function testUblCreditNoteHasBuyerReferenceAndSingleNote(): void
    {
        $invoice = $this->invoice('verlegging', 'creditnota');
        $invoice['notes'] = 'Correctie na overleg';
        $invoice['vin'] = 'WVWZZZ1KZAW000001';
        $xml = (new UblInvoiceBuilder())->build(
            $invoice,
            $this->lines(0),
            $this->supplier(),
            $this->customer()
        );
        self::assertStringContainsString('<cbc:BuyerReference>KLANTREF-42</cbc:BuyerReference>', $xml);
        $doc = new \DOMDocument();
        $doc->loadXML($xml);
        $xpath = new \DOMXPath($doc);
        $xpath->registerNamespace('cbc', 'urn:oasis:names:specification:ubl:schema:xsd:CommonBasicComponents-2');
        $notes = $xpath->query('/*/cbc:Note');
        self::assertNotFalse($notes);
        // R002: wettelijke vermelding + VIN + notitie in één Note.
        self::assertSame(1, $notes->length);
        $noteNode = $notes->item(0);
        $note = $noteNode instanceof \DOMNode ? $noteNode->nodeValue ?? '' : '';
        self::assertStringContainsString('Btw verlegd', $note);
        self::assertStringContainsString('Chassisnummer (VIN): WVWZZZ1KZAW000001', $note);
        self::assertStringContainsString('Correctie na overleg', $note);
    }

    public function testIncomingUblParseReadsReferences(): void
    {
        $invoice = $this->invoice();
        $invoice['purchase_order_reference'] = 'PO-2026-7781';
        $xml = (new UblInvoiceBuilder())->build(
            $invoice,
            $this->lines(21),
            $this->supplier(),
            $this->customer()
        );
        $parsed = (new UblInvoiceBuilder())->parse($xml);
        self::assertTrue($parsed['ok'], implode('; ', $parsed['errors']));
        self::assertSame('KLANTREF-42', $parsed['data']['buyer_reference']);
        self::assertSame('PO-2026-7781', $parsed['data']['purchase_order_reference']);
        $digits = BelgianInvoice::structuredReferenceDigits(BelgianInvoice::structuredReference(101));
        self::assertSame($digits, $parsed['data']['payment_reference']);
    }

    public function testMigrationV49ConsistentWithInit(): void
    {
        $root = dirname(__DIR__, 2);
        foreach (
            ['database/migration_v49_peppol_buyer_reference.sql',
                  'database/docker_init.sql', 'database/prod_init.sql'] as $file
        ) {
            $sql = (string) file_get_contents($root . '/' . $file);
            self::assertStringContainsString('buyer_reference', $sql, $file);
            self::assertStringContainsString('purchase_order_reference', $sql, $file);
        }
        $runner = (string) file_get_contents($root . '/src/Core/MigrationRunner.php');
        self::assertStringContainsString('migration_v49_peppol_buyer_reference.sql', $runner);
    }

    public function testUblSampleGeneratorProducesReferencedSamples(): void
    {
        $root = dirname(__DIR__, 2);
        $dir = sys_get_temp_dir() . '/gp-ubl-samples-' . bin2hex(random_bytes(4));
        $cmd = escapeshellarg(PHP_BINARY) . ' '
            . escapeshellarg($root . '/tools/generate_ubl_samples.php') . ' '
            . escapeshellarg($dir) . ' 2>&1';
        $output = [];
        $exit = 0;
        exec($cmd, $output, $exit);
        self::assertSame(0, $exit, implode("\n", $output));
        $files = glob($dir . '/*.xml') ?: [];
        self::assertCount(9, $files);
        foreach ($files as $file) {
            $xml = (string) file_get_contents($file);
            self::assertMatchesRegularExpression(
                '/<cbc:BuyerReference>|<cac:OrderReference>/',
                $xml,
                basename($file)
            );
            unlink($file);
        }
        rmdir($dir);
        // Gate-script pint de officiële artefacten op SHA-256.
        $gate = (string) file_get_contents($root . '/tools/peppol_schematron_gate.py');
        self::assertStringContainsString('docs.peppol.eu/poacc/billing/3.0/files', $gate);
        self::assertStringContainsString('CEN-EN16931-UBL.sch', $gate);
        self::assertStringContainsString('PEPPOL-EN16931-UBL.sch', $gate);
        $ci = (string) file_get_contents($root . '/.github/workflows/ci.yml');
        self::assertStringContainsString('peppol_schematron_gate.py', $ci);
    }

    public function testUblCreditNoteKeepsRegimeCategory(): void
    {
        $xml = (new UblInvoiceBuilder())->build(
            $this->invoice('verlegging', 'creditnota'),
            $this->lines(0),
            $this->supplier(),
            $this->customer()
        );
        self::assertStringContainsString('<CreditNote', $xml);
        self::assertStringContainsString('<cbc:ID>AE</cbc:ID>', $xml);
        self::assertStringContainsString('<cac:BillingReference>', $xml);
    }
}
