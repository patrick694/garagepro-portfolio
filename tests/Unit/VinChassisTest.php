<?php

declare(strict_types=1);

namespace GaragePro\Tests\Unit;

use GaragePro\Controllers\GarageRegisterController;
use GaragePro\Controllers\InvoiceController;
use GaragePro\Services\BelgianInvoice;
use GaragePro\Services\Invoice\InvoiceEmailRenderer;
use GaragePro\Services\Invoice\InvoicePdfService;
use GaragePro\Services\Peppol\UblInvoiceBuilder;
use GaragePro\Validators\InvoiceValidator;
use GaragePro\Services\CarPassService;
use GaragePro\Services\CodaService;
use GaragePro\Utils\Vin;
use GaragePro\Validators\FleetValidator;
use GaragePro\Validators\VehicleValidator;
use PHPUnit\Framework\TestCase;

/**
 * Chassisnummer (VIN) als kernveld (v42): ISO 3779-formaat hard,
 * controlecijfer alleen als waarschuwing (EU-VINs), uniek onder
 * actieve voertuigen, verplicht bij aankoop/verkoop/register.
 */
class VinChassisTest extends TestCase
{
    /** EU-VIN: formaat geldig, positie 9 is 'Z' (geen NA-check digit). */
    private const EU_VIN = 'WVWZZZ1KZAW000101';
    /** NA-VIN met kloppend controlecijfer (ISO 3779-voorbeeld). */
    private const NA_VIN = '1HGCM82633A004352';

    public function testNormalizeUppercaseAndSeparators(): void
    {
        self::assertSame(self::EU_VIN, Vin::normalize(' wvwzzz1kz-aw000101 '));
        self::assertNull(Vin::normalize(''));
        self::assertNull(Vin::normalize(null));
        self::assertNull(Vin::normalize(['x']));
    }

    public function testFormatValidation(): void
    {
        self::assertTrue(Vin::isValidFormat(self::EU_VIN));
        self::assertTrue(Vin::isValidFormat(strtolower(self::EU_VIN)));
        self::assertFalse(Vin::isValidFormat('WVWZZZ1KZAW00010')); // 16
        self::assertFalse(Vin::isValidFormat('WVWZZZ1KZAW0001011')); // 18
        self::assertFalse(Vin::isValidFormat('WVWZZZ1KIAW000101')); // I
        self::assertFalse(Vin::isValidFormat('WVWZZZ1KOAW000101')); // O
        self::assertFalse(Vin::isValidFormat('WVWZZZ1KQAW000101')); // Q
        self::assertFalse(Vin::isValidFormat('WVWZZZ1K*AW000101'));
        self::assertNull(Vin::errorMessage(''));
        self::assertStringContainsString('17 tekens', (string) Vin::errorMessage('ABC'));
        self::assertStringContainsString(
            'I, O en Q',
            (string) Vin::errorMessage('WVWZZZ1KIAW000101')
        );
    }

    public function testCheckDigitIsWarningNotRejection(): void
    {
        self::assertTrue(Vin::checkDigitValid(self::NA_VIN));
        self::assertFalse(Vin::checkDigitValid(self::EU_VIN));
        // EU-VIN blijft formaat-geldig ondanks afwijkend controlecijfer.
        self::assertNull(Vin::errorMessage(self::EU_VIN));

        $row = Vin::decorate(['vin' => strtolower(self::EU_VIN), 'vin_active' => self::EU_VIN]);
        self::assertSame(self::EU_VIN, $row['vin']);
        self::assertFalse($row['vin_check_digit_valid']);
        self::assertStringContainsString('EU-voertuigen', (string) $row['vin_warning']);
        self::assertArrayNotHasKey('vin_active', $row);

        $row = Vin::decorate(['vin' => self::NA_VIN]);
        self::assertTrue($row['vin_check_digit_valid']);
        self::assertNull($row['vin_warning']);

        $row = Vin::decorate(['vin' => null]);
        self::assertNull($row['vin_check_digit_valid']);
        self::assertNull($row['vin_warning']);
    }

    public function testExtractFromTextOnlyExactValidVin(): void
    {
        self::assertSame(
            self::EU_VIN,
            Vin::extractFromText('Betaling voertuig ' . self::EU_VIN . ' rest')
        );
        self::assertNull(Vin::extractFromText('Betaling F-2026-0101'));
        self::assertNull(Vin::extractFromText('X' . self::EU_VIN)); // deel van langer token
        self::assertNull(Vin::extractFromText('WVWZZZ1KIAW000101')); // I erin
    }

    public function testVehicleValidatorVin(): void
    {
        $v = new VehicleValidator();
        self::assertTrue($v->validate(['license_plate' => '1-ABC-101', 'vin' => self::EU_VIN]));
        self::assertTrue($v->validate(['license_plate' => '1-ABC-101'])); // vin optioneel
        self::assertFalse($v->validate(['license_plate' => '1-ABC-101', 'vin' => 'KORT']));
        self::assertArrayHasKey('vin', $v->getErrors());
        self::assertFalse($v->validateUpdate(['vin' => 'WVWZZZ1KOAW000101']));
        self::assertTrue($v->validateUpdate(['vin' => ''])); // wissen mag
    }

    public function testFleetPurchaseRequiresVin(): void
    {
        $v = new FleetValidator();
        $base = ['make' => 'Ford', 'model' => 'Transit', 'license_plate' => '1-FLT-301'];
        self::assertFalse($v->validate($base + ['purchase_price' => 32500]));
        self::assertArrayHasKey('vin', $v->getErrors());
        self::assertTrue($v->validate($base + [
            'purchase_price' => 32500, 'vin' => 'WF0XXXTTGX0000301',
        ]));
        self::assertTrue($v->validate($base)); // geen aankoopprijs, geen VIN nodig
        self::assertFalse($v->validateUpdate(['purchase_price' => 100, 'vin' => '']));
    }

    public function testRegisterRequiresValidChassis(): void
    {
        $base = ['date_in' => '2026-12-18', 'license_plate' => '1-ABC-101', 'code' => 1];
        $errors = GarageRegisterController::validateEntry($base, true);
        self::assertArrayHasKey('chassis_number', $errors);
        $errors = GarageRegisterController::validateEntry(
            $base + ['chassis_number' => 'DEMOVIN0000000101'],
            true
        );
        self::assertArrayHasKey('chassis_number', $errors);
        self::assertArrayHasKey('vin', $errors);
        self::assertSame([], GarageRegisterController::validateEntry(
            $base + ['chassis_number' => self::EU_VIN],
            true
        ));
        // vin-alias wordt chassis_number, genormaliseerd.
        $data = GarageRegisterController::normalizeVinAlias(['vin' => strtolower(self::EU_VIN)]);
        self::assertSame(self::EU_VIN, $data['chassis_number']);
        self::assertArrayNotHasKey('vin', $data);
        $row = GarageRegisterController::decorateRow(['chassis_number' => self::EU_VIN]);
        self::assertSame(self::EU_VIN, $row['vin']);
        self::assertFalse($row['vin_check_digit_valid']);
    }

    public function testRegisterCsvContainsVin(): void
    {
        $csv = GarageRegisterController::toCsv([[
            'sequence_number' => 1, 'entry_type' => 'entry', 'correction_of_id' => '',
            'date_in' => '2026-12-18', 'date_out' => '', 'license_plate' => '1-ABC-101',
            'chassis_number' => self::EU_VIN, 'vat_number_contractor' => '', 'code' => 1,
            'invoice_number' => 'F-2026-0101', 'description' => 'Onderhoud',
            'is_locked' => 1, 'locked_at' => '', 'created_at' => '',
        ]]);
        self::assertStringContainsString('chassis_number;vin;', $csv);
        self::assertStringContainsString('"' . self::EU_VIN . '";"' . self::EU_VIN . '"', $csv);
    }

    public function testCarPassIdentificationVinPrimary(): void
    {
        $id = CarPassService::identification(strtolower(self::EU_VIN), '1-ABC-101');
        self::assertTrue($id['ok']);
        self::assertSame('vin', $id['identification']);
        self::assertSame(['vin' => self::EU_VIN], $id['payload']);

        $id = CarPassService::identification(null, '1-abc-101');
        self::assertTrue($id['ok']);
        self::assertSame(['licensePlate' => '1ABC101'], $id['payload']);

        $id = CarPassService::identification('ONGELDIG', '1-ABC-101');
        self::assertFalse($id['ok']);
        self::assertStringContainsString('Corrigeer het chassisnummer', (string) $id['error']);

        $id = CarPassService::identification(null, null);
        self::assertFalse($id['ok']);
        self::assertStringContainsString('geen chassisnummer', (string) $id['error']);
    }

    public function testInvoiceSaleMarginRequiresVin(): void
    {
        $v = new InvoiceValidator();
        self::assertFalse($v->validate([
            'customer_id' => 101, 'vat_regime' => 'margeregeling',
        ]));
        self::assertArrayHasKey('vin', $v->getErrors());
        self::assertTrue($v->validate([
            'customer_id' => 101, 'vat_regime' => 'margeregeling', 'vin' => self::EU_VIN,
        ]));
        self::assertTrue($v->validate(['customer_id' => 101, 'vat_regime' => 'standaard']));
        self::assertFalse($v->validate(['customer_id' => 101, 'vin' => 'KORT']));
    }

    public function testLegalDataAndPdfContainVin(): void
    {
        $invoice = [
            'id' => 101, 'invoice_number' => 'F-2026-0101', 'type' => 'factuur',
            'payment_status' => 'verstuurd', 'issue_date' => '2026-12-18',
            'due_date' => '2027-01-17', 'service_date' => '2026-12-17',
            'subtotal' => 200.0, 'vat_amount' => 42.0, 'total' => 242.0,
            'vin' => self::EU_VIN,
            'vehicle' => [
                'id' => 101, 'license_plate' => '1-ABC-101',
                'vin' => self::EU_VIN, 'make' => 'Volkswagen', 'model' => 'Golf',
            ],
            'customer' => [
                'company_name' => '', 'first_name' => 'Jan', 'name' => 'Peeters',
                'address' => 'Kerkstraat 12', 'postal_code' => '9000',
                'city' => 'Gent', 'country' => 'België', 'vat_number' => null,
            ],
            'lines' => [[
                'description' => 'Onderhoud', 'quantity' => 1,
                'unit_price' => 200.0, 'vat_percentage' => 21,
            ]],
        ];
        $bedrijf = [
            'naam' => 'Garage Demo BV', 'rechtsvorm' => 'BV',
            'adres' => 'Voorbeeldstraat 1', 'postcode' => '9000', 'stad' => 'Gent',
            'tel' => '', 'email' => '', 'btw' => 'BE0123456749',
            'kbo' => '0123456749', 'iban' => 'BE68539007547034', 'bic' => 'BBRUBEBB',
        ];
        $legal = InvoiceController::legalData($invoice, $bedrijf);
        self::assertSame(self::EU_VIN, $legal['vin']);
        self::assertSame(self::EU_VIN, $legal['vehicle']['vin']);
        self::assertSame('1-ABC-101', $legal['vehicle']['license_plate']);
        self::assertFalse($legal['vehicle']['vin_check_digit_valid']);

        $html = (new InvoicePdfService(new InvoiceEmailRenderer()))
            ->renderHtml($invoice, $bedrijf, 'Factuur');
        self::assertStringContainsString('Chassisnummer (VIN):', $html);
        self::assertStringContainsString(self::EU_VIN, $html);
        self::assertStringContainsString('Volkswagen Golf (1-ABC-101)', $html);
    }

    public function testUblVinNoteAndParse(): void
    {
        $builder = new UblInvoiceBuilder();
        $invoice = [
            'invoice_number' => 'F-2026-0101', 'type' => 'factuur',
            'issue_date' => '2026-12-18', 'due_date' => '2027-01-17',
            'service_date' => '2026-12-17',
            'structured_reference' => BelgianInvoice::structuredReference(101),
            'vat_regime' => 'standaard', 'vin' => self::EU_VIN,
            'buyer_reference' => 'KLANTREF-42',
        ];
        $lines = [[
            'description' => 'Onderhoud', 'quantity' => 1,
            'unit_price' => 100.0, 'vat_percentage' => 21,
        ]];
        $supplier = [
            'name' => 'Garage Demo BV', 'street' => 'Voorbeeldstraat 1',
            'postal_code' => '9000', 'city' => 'Gent', 'country_code' => 'BE',
            'vat_number' => 'BE0123456749', 'enterprise_number' => '0123456749',
            'iban' => 'BE68539007547034', 'bic' => 'BBRUBEBB', 'email' => '',
        ];
        $customer = [
            'name' => 'Bakkerij Voorbeeld BV', 'street' => 'Demolaan 2',
            'postal_code' => '2000', 'city' => 'Antwerpen', 'country_code' => 'BE',
            'vat_number' => 'BE0987654394', 'enterprise_number' => '0987654394',
            'email' => '',
        ];
        self::assertSame([], $builder->validate($invoice, $lines, $supplier, $customer));
        $xml = $builder->build($invoice, $lines, $supplier, $customer);
        self::assertStringContainsString(
            '<cbc:Note>Chassisnummer (VIN): ' . self::EU_VIN . '</cbc:Note>',
            $xml
        );
        self::assertStringNotContainsString('AdditionalDocumentReference', $xml);
        $parsed = $builder->parse($xml);
        self::assertTrue($parsed['ok']);
        self::assertSame(self::EU_VIN, $parsed['data']['vin']);

        $invoice['vin'] = 'ONGELDIG';
        self::assertNotSame([], $builder->validate($invoice, $lines, $supplier, $customer));
    }

    public function testCodaVinReferenceIsExactAndUniqueOnly(): void
    {
        self::assertSame(
            self::EU_VIN,
            CodaService::vinFromCommunication('Betaling voertuig ' . self::EU_VIN)
        );
        self::assertNull(CodaService::vinFromCommunication('Betaling F-2026-0101'));
        self::assertNull(CodaService::vinFromCommunication('Deel WVWZZZ1KZAW'));
        self::assertSame(101, CodaService::selectUniqueVinInvoice([101]));
        self::assertSame(101, CodaService::selectUniqueVinInvoice([101, 101]));
        self::assertNull(CodaService::selectUniqueVinInvoice([]));
        self::assertNull(CodaService::selectUniqueVinInvoice([101, 102]));
    }

    public function testMigrationV42Contract(): void
    {
        $root = dirname(__DIR__, 2);
        $migration = (string) file_get_contents($root . '/database/migration_v42_vin_chassis.sql');
        self::assertStringContainsString('uk_vehicles_vin_active', $migration);
        self::assertStringContainsString('vin_active', $migration);
        self::assertStringContainsString('fleet_vehicles', $migration);
        self::assertStringContainsString('invoices', $migration);
        $init = (string) file_get_contents($root . '/database/docker_init.sql');
        self::assertStringContainsString("'migration_v42_vin_chassis.sql'", $init);
        self::assertStringContainsString("'migration_v43_vin_register_fix.sql'", $init);
        $fix = (string) file_get_contents(
            $root . '/database/migration_v43_vin_register_fix.sql'
        );
        self::assertStringContainsString('COLLATE utf8mb4_unicode_ci', $fix);
        self::assertStringContainsString('idx_gr_chassis_plate', $fix);
        self::assertStringContainsString('uk_vehicles_vin_active', $init);
        self::assertStringNotContainsString("'DEMOVIN000", $init);
        // Seed-VINs zijn formaat-geldig (fictief).
        foreach (['WVWZZZ1KZAW000101', 'VF1RFB00G00000102', 'WF0XXXTTGX0000301'] as $seed) {
            self::assertTrue(Vin::isValidFormat($seed), $seed);
            self::assertStringContainsString($seed, $init);
        }
    }
}
