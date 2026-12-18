<?php

declare(strict_types=1);

namespace GaragePro\Tests\Unit;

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
        self::assertStringContainsString('uk_vehicles_vin_active', $init);
        self::assertStringNotContainsString("'DEMOVIN000", $init);
        // Seed-VINs zijn formaat-geldig (fictief).
        foreach (['WVWZZZ1KZAW000101', 'VF1RFB00G00000102', 'WF0XXXTTGX0000301'] as $seed) {
            self::assertTrue(Vin::isValidFormat($seed), $seed);
            self::assertStringContainsString($seed, $init);
        }
    }
}
