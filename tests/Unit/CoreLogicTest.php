<?php

declare(strict_types=1);

namespace GaragePro\Tests\Unit;

use GaragePro\Config\Permissions;
use GaragePro\Utils\Crypto;
use GaragePro\Utils\SecurityHelper;
use GaragePro\Validators\CustomerValidator;
use GaragePro\Validators\VehicleValidator;
use PHPUnit\Framework\TestCase;

/**
 * Pure-logica dekking voor kernonderdelen die eerder ongetest waren:
 * encryptie-at-rest, RBAC-matrix, security-helpers en validators.
 */
class CoreLogicTest extends TestCase
{
    public function testCryptoRoundtripAndTamper(): void
    {
        $cipher = Crypto::encrypt('geheim-wachtwoord');
        self::assertNotNull($cipher);
        self::assertStringStartsWith('enc:v1:', $cipher);
        self::assertStringNotContainsString('geheim', $cipher);
        self::assertSame('geheim-wachtwoord', Crypto::decrypt($cipher));

        // Idempotent: al versleuteld blijft ongewijzigd; leeg/null ook.
        self::assertSame($cipher, Crypto::encrypt($cipher));
        self::assertNull(Crypto::encrypt(null));
        self::assertSame('', Crypto::encrypt(''));
        // Plaintext (legacy) blijft leesbaar.
        self::assertSame('oud-plain', Crypto::decrypt('oud-plain'));
        // Gemanipuleerde ciphertext geeft null, geen uitzondering.
        self::assertNull(Crypto::decrypt('enc:v1:' . base64_encode(str_repeat('x', 40))));
        self::assertNull(Crypto::decrypt('enc:v1:!!!geen-base64!!!'));
    }

    public function testPermissionsMatrix(): void
    {
        // Admin mag alles, ook onbekende resources.
        self::assertTrue(Permissions::check('customer', 'gdpr_erase', 'admin'));
        self::assertTrue(Permissions::check('onbekend', 'iets', 'admin'));
        // Exacte regel wint van wildcard.
        self::assertTrue(Permissions::check('customer', 'index', 'monteur'));
        self::assertFalse(Permissions::check('customer', 'store', 'monteur'));
        self::assertTrue(Permissions::check('customer', 'store', 'receptie'));
        // Admin-only regels ([] in de matrix).
        self::assertFalse(Permissions::check('customer', 'gdpr_erase', 'receptie'));
        self::assertFalse(Permissions::check('supplier', 'credentials', 'boekhouding'));
        // Deny by default.
        self::assertFalse(Permissions::check('onbekend', 'index', 'receptie'));
        self::assertContains('admin', Permissions::getAllowedRoles('customer', 'index'));
    }

    public function testSecurityHelper(): void
    {
        self::assertSame('100\\%\\_\\\\', SecurityHelper::escapeSqlLike('100%_\\'));
        self::assertTrue(SecurityHelper::isValidJwtFormat('a.b.c'));
        self::assertFalse(SecurityHelper::isValidJwtFormat('a.b'));
        self::assertFalse(SecurityHelper::isValidJwtFormat('a..c'));
        self::assertTrue(SecurityHelper::isValidEmail('a@b.be'));
        self::assertFalse(SecurityHelper::isValidEmail('geen-email'));
        self::assertSame(64, strlen(SecurityHelper::generateToken(64)));
        self::assertSame(32, strlen(SecurityHelper::generateToken(32)));
        $headers = SecurityHelper::getSecurityHeaders();
        self::assertSame('nosniff', $headers['X-Content-Type-Options']);
        self::assertStringContainsString("default-src 'self'", $headers['Content-Security-Policy']);
        $hash = SecurityHelper::hashPassword('wachtwoord123');
        self::assertTrue(SecurityHelper::verifyPassword('wachtwoord123', $hash));
        self::assertFalse(SecurityHelper::verifyPassword('fout', $hash));
    }

    public function testCustomerValidator(): void
    {
        $v = new CustomerValidator();
        self::assertTrue($v->validate(['name' => 'Jan Peeters', 'email' => 'jan@example.be']));
        self::assertFalse($v->validate(['email' => 'jan@example.be'])); // naam verplicht
        self::assertFalse($v->validate(['name' => 'J'])); // te kort
        self::assertFalse($v->validate(['name' => 'Jan', 'email' => 'geen-email']));
        self::assertFalse($v->validate(['name' => 'Jan', 'type' => 'onbekend']));
        self::assertTrue($v->validate(['name' => 'Garage BV', 'type' => 'zakelijk', 'vat_number' => 'BE0123456789']));
        self::assertFalse($v->validate(['name' => 'Garage BV', 'vat_number' => '123']));
    }

    public function testVehicleValidator(): void
    {
        $v = new VehicleValidator();
        self::assertTrue($v->validate(['customer_id' => 1, 'license_plate' => '1-ABC-123']));
        self::assertFalse($v->validate(['customer_id' => 1])); // kenteken verplicht
        self::assertFalse($v->validate(['license_plate' => '1-ABC-123', 'vin' => 'TEKORT']));
        self::assertTrue($v->validate(['license_plate' => '1-ABC-123', 'vin' => 'WVWZZZ1KZAW000001']));
        self::assertFalse($v->validate(['license_plate' => '1-ABC-123', 'fuel_type' => 'waterstof']));
        self::assertFalse($v->validate(['license_plate' => '1-ABC-123', 'mileage' => -5]));
    }
}
