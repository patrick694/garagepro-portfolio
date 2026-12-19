<?php

declare(strict_types=1);

namespace GaragePro\Tests\Unit;

use GaragePro\Controllers\GarageRegisterController;
use GaragePro\Controllers\InvoiceController;
use GaragePro\Services\BelgianInvoice;
use GaragePro\Services\CarPassActivityMapper;
use GaragePro\Services\Invoice\InvoiceEmailRenderer;
use GaragePro\Services\Invoice\InvoicePdfService;
use GaragePro\Services\Peppol\MockPeppolAccessPoint;
use GaragePro\Services\Peppol\UblInvoiceBuilder;
use GaragePro\Services\PeppolService;
use PHPUnit\Framework\TestCase;

/**
 * Belgische wetgeving (v39): Peppol UBL BIS 3.0, OGM/EPC, wettelijke
 * factuurvermeldingen, inkomende UBL, register-onwijzigbaarheid en
 * Car-Pass queue/retry-contracten. Pure logica, geen DB nodig.
 */
class BelgianLegislationTest extends TestCase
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
    private function customer(): array
    {
        return [
            'name' => 'Bakkerij Voorbeeld BV',
            'street' => 'Demolaan 2',
            'postal_code' => '2000',
            'city' => 'Antwerpen',
            'country_code' => 'BE',
            'vat_number' => 'BE0987654394',
            'enterprise_number' => '0987654394',
            'email' => 'boekhouding@voorbeeld.example',
        ];
    }

    /** @return array<int, array<string, mixed>> */
    private function lines(): array
    {
        return [
            ['description' => 'Onderhoudsbeurt', 'quantity' => 1, 'unit_price' => 100.0, 'vat_percentage' => 21],
            ['description' => 'Band', 'quantity' => 2, 'unit_price' => 50.0, 'vat_percentage' => 6],
        ];
    }

    /** @return array<string, mixed> */
    private function invoice(string $type = 'factuur'): array
    {
        return [
            'invoice_number' => 'F-2026-0101',
            'type' => $type,
            'issue_date' => '2026-12-18',
            'due_date' => '2027-01-17',
            'service_date' => '2026-12-17',
            'structured_reference' => BelgianInvoice::structuredReference(101),
            'vat_regime' => 'standaard',
            'buyer_reference' => 'KLANTREF-42',
            'original_invoice_number' => $type === 'creditnota' ? 'F-2026-0100' : '',
        ];
    }

    // ── OGM / EPC / btw-nummer ────────────────────────────────────────

    public function testStructuredReferenceMod97(): void
    {
        $ref = BelgianInvoice::structuredReference(101);
        self::assertMatchesRegularExpression('/^\+\+\+\d{3}\/\d{4}\/\d{5}\+\+\+$/', $ref);
        self::assertTrue(BelgianInvoice::isValidStructuredReference($ref));
        // Basis 0 -> controlegetal 97 (niet 00).
        self::assertStringEndsWith('/00097+++', BelgianInvoice::structuredReference(0));
        self::assertFalse(BelgianInvoice::isValidStructuredReference('+++000/0000/00102+++'));
        self::assertFalse(BelgianInvoice::isValidStructuredReference('F-2026-0101'));
    }

    public function testEpcPayload(): void
    {
        $ref = BelgianInvoice::structuredReference(101);
        $epc = BelgianInvoice::epcPayload('Garage Demo BV', 'BE68 5390 0754 7034', 227.0, $ref, 'BBRUBEBB');
        self::assertSame([], $epc['errors']);
        $lines = explode("\n", $epc['payload']);
        self::assertSame(['BCD', '002', '1', 'SCT', 'BBRUBEBB'], array_slice($lines, 0, 5));
        self::assertSame('EUR227.00', $lines[7]);
        self::assertSame(BelgianInvoice::structuredReferenceDigits($ref), $lines[9]);

        $bad = BelgianInvoice::epcPayload('', 'BE00', 0.0, 'ongeldig');
        self::assertSame('', $bad['payload']);
        self::assertNotEmpty($bad['errors']);
    }

    public function testBelgianVatValidation(): void
    {
        self::assertTrue(BelgianInvoice::isValidBelgianVat('BE0123.456.749'));
        self::assertFalse(BelgianInvoice::isValidBelgianVat('BE0123456700'));
        self::assertFalse(BelgianInvoice::isValidBelgianVat('0123456749'));
        self::assertSame('0123456749', BelgianInvoice::enterpriseNumber('BE0123.456.749'));
        self::assertNull(BelgianInvoice::enterpriseNumber(''));
    }

    public function testTaxBreakdownPerRate(): void
    {
        $breakdown = BelgianInvoice::taxBreakdown($this->lines());
        self::assertCount(2, $breakdown);
        self::assertSame(6.0, $breakdown[0]['rate']);
        self::assertSame(100.0, $breakdown[0]['taxable']);
        self::assertSame(6.0, $breakdown[0]['vat']);
        self::assertSame(21.0, $breakdown[1]['vat']);
    }

    public function testLegalMentionsPerRegime(): void
    {
        self::assertSame([], BelgianInvoice::legalMentions('standaard'));
        self::assertStringContainsString('winstmarge', BelgianInvoice::legalMentions('margeregeling')[0]);
        self::assertStringContainsString('verlegd', BelgianInvoice::legalMentions('verlegging')[0]);
        self::assertStringContainsString('Vrijgesteld', BelgianInvoice::legalMentions('vrijgesteld')[0]);
    }

    public function testNumberingCheckFindsGapsAndDuplicates(): void
    {
        $check = BelgianInvoice::numberingCheck(['F-2026-0101', 'F-2026-0103', 'F-2026-0103']);
        self::assertSame([102], $check['gaps']);
        self::assertSame(['F-2026-0103'], $check['duplicates']);
    }

    // ── UBL generatie / validatie ─────────────────────────────────────

    public function testUblInvoiceStructure(): void
    {
        $xml = (new UblInvoiceBuilder())->build(
            $this->invoice(),
            $this->lines(),
            $this->supplier(),
            $this->customer()
        );
        self::assertStringContainsString('<Invoice', $xml);
        self::assertStringContainsString('urn:fdc:peppol.eu:2017:poacc:billing:3.0', $xml);
        self::assertStringContainsString('<cbc:InvoiceTypeCode>380</cbc:InvoiceTypeCode>', $xml);
        // Scheme 0208 met ondernemingsnummer (zonder BE).
        self::assertStringContainsString('schemeID="0208">0123456749<', $xml);
        self::assertStringContainsString('schemeID="0208">0987654394<', $xml);
        self::assertStringContainsString('<cbc:CompanyID>BE0123456749</cbc:CompanyID>', $xml);
        // Btw per tarief: twee TaxSubtotal-blokken.
        self::assertSame(2, substr_count($xml, '<cac:TaxSubtotal>'));
        self::assertStringContainsString('<cbc:PayableAmount currencyID="EUR">227.00</cbc:PayableAmount>', $xml);
        // Gestructureerde mededeling als PaymentID (12 cijfers).
        $digits = BelgianInvoice::structuredReferenceDigits(BelgianInvoice::structuredReference(101));
        self::assertStringContainsString("<cbc:PaymentID>{$digits}</cbc:PaymentID>", $xml);
        self::assertStringContainsString('<cbc:StartDate>2026-12-17</cbc:StartDate>', $xml);
    }

    public function testUblCreditNoteStructure(): void
    {
        $xml = (new UblInvoiceBuilder())->build(
            $this->invoice('creditnota'),
            $this->lines(),
            $this->supplier(),
            $this->customer()
        );
        self::assertStringContainsString('<CreditNote', $xml);
        self::assertStringContainsString('<cbc:CreditNoteTypeCode>381</cbc:CreditNoteTypeCode>', $xml);
        self::assertStringContainsString('<cac:BillingReference>', $xml);
        self::assertStringContainsString('<cbc:ID>F-2026-0100</cbc:ID>', $xml);
        self::assertStringContainsString('<cac:CreditNoteLine>', $xml);
    }

    public function testUblValidationDutchErrors(): void
    {
        $builder = new UblInvoiceBuilder();
        $customer = $this->customer();
        $customer['vat_number'] = '';
        $customer['street'] = '';
        $errors = $builder->validate($this->invoice(), [], $this->supplier(), $customer);
        $joined = implode(' ', $errors);
        self::assertStringContainsString('geen btw-nummer', $joined);
        self::assertStringContainsString('straat ontbreekt', $joined);
        self::assertStringContainsString('geen lijnen', $joined);

        $credit = $this->invoice('creditnota');
        $credit['original_invoice_number'] = '';
        $errors = $builder->validate($credit, $this->lines(), $this->supplier(), $this->customer());
        self::assertStringContainsString('oorspronkelijke factuurnummer', implode(' ', $errors));
    }

    public function testUblReverseChargeCategory(): void
    {
        $invoice = $this->invoice();
        $invoice['vat_regime'] = 'verlegging';
        $lines = [['description' => 'Dienst', 'quantity' => 1, 'unit_price' => 100.0, 'vat_percentage' => 0]];
        $xml = (new UblInvoiceBuilder())->build($invoice, $lines, $this->supplier(), $this->customer());
        self::assertStringContainsString('<cbc:ID>AE</cbc:ID>', $xml);
        self::assertStringContainsString('Btw verlegd', $xml);
    }

    // ── Inkomende UBL ─────────────────────────────────────────────────

    public function testIncomingUblParseAndIdempotencyKey(): void
    {
        $xml = (new UblInvoiceBuilder())->build(
            $this->invoice(),
            $this->lines(),
            $this->supplier(),
            $this->customer()
        );
        $parsed = (new UblInvoiceBuilder())->parse($xml);
        self::assertTrue($parsed['ok'], implode('; ', $parsed['errors']));
        self::assertSame('F-2026-0101', $parsed['data']['invoice_number']);
        self::assertSame('BE0123456749', $parsed['data']['supplier_key']);
        self::assertSame(227.0, $parsed['data']['payable']);
        self::assertCount(2, $parsed['data']['lines']);
        // Zelfde XML opnieuw parsen geeft dezelfde idempotentie-sleutel.
        $again = (new UblInvoiceBuilder())->parse($xml);
        self::assertSame($parsed['data']['supplier_key'], $again['data']['supplier_key']);
    }

    public function testIncomingUblRejectsXxeAndGarbage(): void
    {
        $builder = new UblInvoiceBuilder();
        $xxe = '<?xml version="1.0"?><!DOCTYPE Invoice [<!ENTITY x SYSTEM "file:///etc/passwd">]>'
            . '<Invoice><ID>&x;</ID></Invoice>';
        self::assertFalse($builder->parse($xxe)['ok']);
        self::assertFalse($builder->parse('geen xml')['ok']);
        self::assertFalse($builder->parse('<Order><ID>1</ID></Order>')['ok']);
    }

    public function testMockAccessPointLookupAndFlow(): void
    {
        $mock = new MockPeppolAccessPoint();
        $lookup = $mock->lookupParticipant('BE0123.456.749');
        self::assertTrue($lookup['format_valid']);
        self::assertSame('0208', $lookup['endpoint_scheme']);
        self::assertSame('0123456749', $lookup['endpoint_id']);
        self::assertNull($lookup['registered']);
        self::assertFalse($mock->lookupParticipant('BE0123456700')['format_valid']);

        $sent = $mock->sendUbl('<Invoice/>', []);
        self::assertTrue($sent['success']);
        self::assertSame('sent', $sent['status'] ?? null);
        self::assertSame('delivered', $mock->status((string) ($sent['document_id'] ?? ''))['status'] ?? null);
    }

    public function testPeppolStatusNormalization(): void
    {
        self::assertSame('queued', PeppolService::normalizeStatus('pending'));
        self::assertSame('failed', PeppolService::normalizeStatus('error'));
        self::assertSame('delivered', PeppolService::normalizeStatus('delivered'));
        self::assertNull(PeppolService::normalizeStatus(null));
    }

    // ── Factuur legal data + PDF ──────────────────────────────────────

    public function testLegalDataContainsAllMentions(): void
    {
        $invoice = $this->invoice() + [
            'id' => 101,
            'payment_status' => 'verstuurd',
            'subtotal' => 200.0,
            'vat_amount' => 27.0,
            'total' => 227.0,
            'customer' => [
                'company_name' => 'Bakkerij Voorbeeld BV', 'first_name' => '', 'name' => '',
                'address' => 'Demolaan 2', 'postal_code' => '2000', 'city' => 'Antwerpen',
                'country' => 'België', 'vat_number' => 'BE0987654394',
            ],
            'lines' => $this->lines(),
        ];
        $bedrijf = [
            'naam' => 'Garage Demo BV', 'rechtsvorm' => 'BV', 'adres' => 'Voorbeeldstraat 1',
            'postcode' => '9000', 'stad' => 'Gent', 'btw' => 'BE0123456749',
            'kbo' => '0123456749', 'iban' => 'BE68539007547034', 'bic' => 'BBRUBEBB',
        ];
        $legal = InvoiceController::legalData($invoice, $bedrijf);
        self::assertTrue($legal['immutable']);
        self::assertSame(30, $legal['payment_days']);
        self::assertSame('2026-12-17', $legal['service_date']);
        self::assertCount(2, $legal['tax_breakdown']);
        self::assertNotNull($legal['epc_payload']);
        self::assertTrue(BelgianInvoice::isValidStructuredReference($legal['structured_reference']));
        self::assertSame('2036-12-18', $legal['archive']['retain_until']);
    }

    public function testPdfHtmlLegalMentions(): void
    {
        // GP-067: margeregeling vermeldt geen btw apart; de fixture
        // is regime-consistent (0%-lijnen, btw 0) in plaats van de
        // oude 21/6%-lijnen onder een marge-regime.
        $invoice = array_merge($this->invoice(), [
            'id' => 101,
            'vat_regime' => 'margeregeling',
            'subtotal' => 200.0,
            'vat_amount' => 0.0,
            'total' => 200.0,
            'customer' => [
                'company_name' => 'Bakkerij Voorbeeld BV', 'first_name' => '', 'name' => '',
                'address' => 'Demolaan 2', 'postal_code' => '2000', 'city' => 'Antwerpen',
                'vat_number' => 'BE0987654394',
            ],
            'lines' => [
                ['description' => 'Gebruikte wagen', 'quantity' => 1, 'unit_price' => 200.0, 'vat_percentage' => 0],
            ],
        ]);
        $bedrijf = [
            'naam' => 'Garage Demo BV', 'rechtsvorm' => 'BV', 'adres' => 'Voorbeeldstraat 1',
            'postcode' => '9000', 'stad' => 'Gent', 'tel' => '', 'email' => '',
            'btw' => 'BE0123456749', 'iban' => 'BE68539007547034', 'bic' => 'BBRUBEBB',
        ];
        $html = (new InvoicePdfService(new InvoiceEmailRenderer()))
            ->renderHtml($invoice, $bedrijf, 'Factuur');
        self::assertStringContainsString('Gestructureerde mededeling', $html);
        self::assertStringContainsString('Datum dienst', $html);
        self::assertStringContainsString('17/12/2026', $html);
        self::assertStringContainsString('Maatstaf 0,0%', $html);
        self::assertStringNotContainsString('Maatstaf 21,0%', $html);
        self::assertStringContainsString('Totaal incl. btw', $html);
        self::assertStringContainsString('winstmarge', $html);
        self::assertStringContainsString('EPC-betaal-QR payload', $html);
        self::assertStringContainsString('betaaltermijn 30 dagen', $html);
    }

    // ── Register + Car-Pass contracten ────────────────────────────────

    public function testGarageRegisterCsvExport(): void
    {
        $csv = GarageRegisterController::toCsv([[
            'sequence_number' => 1, 'entry_type' => 'entry', 'correction_of_id' => '',
            'date_in' => '2026-12-18', 'date_out' => '', 'license_plate' => '1-ABC-123',
            'chassis_number' => 'VIN123', 'vat_number_contractor' => '', 'code' => 1,
            'invoice_number' => 'F-2026-0101', 'description' => 'Onderhoud; "test"',
            'is_locked' => 1, 'locked_at' => '2026-12-18 10:00:00',
            'created_at' => '2026-12-18 09:00:00',
        ]]);
        self::assertStringStartsWith("\xEF\xBB\xBF", $csv);
        self::assertStringContainsString('sequence_number;entry_type;correction_of_id', $csv);
        self::assertStringContainsString('"Onderhoud; ""test"""', $csv);
    }

    public function testRegisterImmutabilityAndCorrectionRoutesExist(): void
    {
        $root = dirname(__DIR__, 2);
        $controller = (string) file_get_contents($root . '/src/Controllers/GarageRegisterController.php');
        self::assertStringContainsString('tegenboeking', $controller);
        self::assertStringContainsString("'LOCKED'", $controller);
        $routes = (string) file_get_contents($root . '/routes/fleet.php');
        self::assertStringContainsString('/garage-register/export', $routes);
        self::assertStringContainsString('/garage-register/{id}/correction', $routes);
        // Export-route staat vóór {id} (anders matcht {id}="export").
        self::assertLessThan(
            strpos($routes, '/garage-register/{id}'),
            strpos($routes, '/garage-register/export')
        );
    }

    public function testCarPassQueueRetryContract(): void
    {
        $root = dirname(__DIR__, 2);
        $service = (string) file_get_contents($root . '/src/Services/CarPassService.php');
        self::assertStringContainsString('function queueForWorkorder', $service);
        self::assertStringContainsString('function retryForWorkorder', $service);
        self::assertStringContainsString('function queueIfAutoEnabled', $service);
        self::assertStringContainsString("'queued'", $service);
        $statusService = (string) file_get_contents($root . '/src/Services/WorkorderStatusService.php');
        self::assertStringContainsString('queueIfAutoEnabled', $statusService);
        $routes = (string) file_get_contents($root . '/routes/integrations.php');
        foreach (['carpass/queue', 'carpass/retry', 'carpass/workorder-status', 'carpass/standard-terms'] as $r) {
            self::assertStringContainsString($r, $routes);
        }
        // Standaardtermen komen uit de mapper, met echte sub-activiteit.
        $activities = (new CarPassActivityMapper())->getAllActivities();
        self::assertNotEmpty($activities);
        foreach ($activities as $activity) {
            self::assertNotSame('', $activity['sub']);
        }
    }

    public function testMigrationV39ConsistentWithDockerInit(): void
    {
        $root = dirname(__DIR__, 2);
        $migration = (string) file_get_contents(
            $root . '/database/migration_v39_belgian_legislation.sql'
        );
        $dockerInit = (string) file_get_contents($root . '/database/docker_init.sql');
        foreach (
            ['incoming_invoices', 'structured_reference', 'vat_regime',
                  'correction_of_id', 'mock_mode', 'access_point'] as $needle
        ) {
            self::assertStringContainsString($needle, $migration);
            self::assertStringContainsString($needle, $dockerInit);
        }
    }
}
