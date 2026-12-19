<?php

declare(strict_types=1);

namespace GaragePro\Tests\Unit;

use GaragePro\Config\BootGuard;
use GaragePro\Utils\Crypto;
use PHPUnit\Framework\TestCase;

/**
 * GP-062: ENCRYPTION_KEY verplicht in productie (incl. demo-stack,
 * die ook APP_ENV=production draait), .jwt_secret-fallback alleen in
 * expliciete development, en legacy credentials (versleuteld met de
 * van JWT_SECRET afgeleide sleutel) blijven leesbaar zodra
 * ENCRYPTION_KEY gezet wordt (read-only fallback; nieuwe encryptie
 * gebruikt altijd ENCRYPTION_KEY).
 */
class Gp062EncryptionKeyTest extends TestCase
{
    /** @var array<string, string|false> */
    private array $savedEnv = [];
    /** @var array<string, mixed> */
    private array $savedServerEnv = [];

    protected function setUp(): void
    {
        foreach (['APP_ENV', 'ENCRYPTION_KEY', 'JWT_SECRET'] as $key) {
            $this->savedEnv[$key] = getenv($key);
            $this->savedServerEnv[$key] = $_ENV[$key] ?? null;
        }
    }

    protected function tearDown(): void
    {
        foreach ($this->savedEnv as $key => $value) {
            if ($value === false) {
                putenv($key);
            } else {
                putenv($key . '=' . $value);
            }
            if ($this->savedServerEnv[$key] === null) {
                unset($_ENV[$key]);
            } else {
                $_ENV[$key] = $this->savedServerEnv[$key];
            }
        }
    }

    private function setEnv(string $appEnv, ?string $encryptionKey, ?string $jwtSecret): void
    {
        putenv('APP_ENV=' . $appEnv);
        $_ENV['APP_ENV'] = $appEnv;
        foreach (['ENCRYPTION_KEY' => $encryptionKey, 'JWT_SECRET' => $jwtSecret] as $key => $value) {
            if ($value === null) {
                putenv($key);
                unset($_ENV[$key]);
            } else {
                putenv($key . '=' . $value);
                $_ENV[$key] = $value;
            }
        }
    }

    /** @return array<string, string> */
    private function strongProdEnv(): array
    {
        return [
            'APP_ENV' => 'production',
            'JWT_SECRET' => str_repeat('a1', 32),
            'DB_PASSWORD' => str_repeat('b2', 16),
            'CRON_SECRET' => str_repeat('c3', 16),
            'ENCRYPTION_KEY' => base64_encode(str_repeat('k', 32)),
        ];
    }

    public function testEncryptionKeyVerplichtInProductie(): void
    {
        $env = $this->strongProdEnv();
        unset($env['ENCRYPTION_KEY']);
        try {
            BootGuard::assertProductionSecrets($env);
            self::fail('productie zonder ENCRYPTION_KEY moet fail-closed weigeren');
        } catch (\RuntimeException $e) {
            self::assertStringContainsString('ENCRYPTION_KEY', $e->getMessage());
        }
    }

    public function testEncryptionKeyTeKortOfZwakInProductie(): void
    {
        foreach (['kort', 'demo-encryption-key-voorbeeld-123456'] as $weak) {
            $env = $this->strongProdEnv();
            $env['ENCRYPTION_KEY'] = $weak;
            try {
                BootGuard::assertProductionSecrets($env);
                self::fail("zwakke ENCRYPTION_KEY '{$weak}' moet geweigerd worden");
            } catch (\RuntimeException $e) {
                self::assertStringContainsString('ENCRYPTION_KEY', $e->getMessage());
            }
        }
    }

    public function testEncryptionKeyOokVerplichtInDemoStack(): void
    {
        // Demo draait APP_ENV=production + DEMO_MODE; de overige
        // demo-secrets blijven toegestaan, ENCRYPTION_KEY niet leeg.
        $demo = [
            'APP_ENV' => 'production',
            'DEMO_MODE' => 'true',
            'JWT_SECRET' => 'demo-jwt',
        ];
        try {
            BootGuard::assertProductionSecrets($demo);
            self::fail('demo zonder ENCRYPTION_KEY moet fail-closed weigeren');
        } catch (\RuntimeException $e) {
            self::assertStringContainsString('ENCRYPTION_KEY', $e->getMessage());
        }
        $demo['ENCRYPTION_KEY'] = base64_encode(str_repeat('k', 32));
        BootGuard::assertProductionSecrets($demo);
        $this->addToAssertionCount(1);
    }

    public function testEncryptionKeyNietVerplichtInDevelopmentEnTesting(): void
    {
        BootGuard::assertProductionSecrets(['APP_ENV' => 'development']);
        BootGuard::assertProductionSecrets(['APP_ENV' => 'testing']);
        BootGuard::assertProductionSecrets($this->strongProdEnv());
        $this->addToAssertionCount(3);
    }

    public function testJwtSecretFallbackAlleenInDevelopment(): void
    {
        $dir = sys_get_temp_dir() . '/gp062-' . bin2hex(random_bytes(4));
        mkdir($dir);
        $file = $dir . '/.jwt_secret';
        try {
            // Development zonder secret: persistent bestand (bestaand gedrag).
            $secret = BootGuard::jwtSecret(['APP_ENV' => 'development'], $file);
            self::assertGreaterThanOrEqual(32, strlen($secret));
            self::assertSame($secret, BootGuard::jwtSecret(['APP_ENV' => 'development'], $file));
            // Placeholder in development valt ook terug op het bestand.
            self::assertSame($secret, BootGuard::jwtSecret(
                ['APP_ENV' => 'development', 'JWT_SECRET' => 'your-secret-key-change-in-production'],
                $file
            ));
            // Gezette secret wint altijd.
            self::assertSame('gezet-secret', BootGuard::jwtSecret(
                ['APP_ENV' => 'testing', 'JWT_SECRET' => 'gezet-secret'],
                $file
            ));
            // Buiten development: hard falen, geen bestand-fallback.
            foreach (['testing', 'production', 'staging', ''] as $appEnv) {
                try {
                    BootGuard::jwtSecret(['APP_ENV' => $appEnv], $dir . '/nooit');
                    self::fail("APP_ENV='{$appEnv}' zonder JWT_SECRET moet hard falen");
                } catch (\RuntimeException $e) {
                    self::assertStringContainsString('JWT_SECRET', $e->getMessage());
                }
                self::assertFileDoesNotExist($dir . '/nooit');
            }
        } finally {
            @unlink($file);
            @rmdir($dir);
        }
    }

    public function testLegacyCredentialsBlijvenLeesbaarNaEncryptionKey(): void
    {
        // Legacy: geen ENCRYPTION_KEY, sleutel afgeleid van JWT_SECRET.
        $this->setEnv('testing', null, 'legacy-jwt-secret-voor-test-1234567890');
        $legacyCipher = Crypto::encrypt('oud-credential');
        self::assertNotNull($legacyCipher);
        self::assertStringStartsWith('enc:v1:', (string) $legacyCipher);

        // Migratie: ENCRYPTION_KEY zetten mag bestaande data niet breken.
        $this->setEnv(
            'production',
            base64_encode(str_repeat('k', 32)),
            'legacy-jwt-secret-voor-test-1234567890'
        );
        self::assertSame('oud-credential', Crypto::decrypt($legacyCipher));

        // Nieuwe encryptie gebruikt ENCRYPTION_KEY: ook zonder
        // JWT_SECRET (rotatie) blijft ze leesbaar, legacy niet meer.
        $newCipher = Crypto::encrypt('nieuw-credential');
        $this->setEnv('production', base64_encode(str_repeat('k', 32)), null);
        self::assertSame('nieuw-credential', Crypto::decrypt($newCipher));
        self::assertNull(Crypto::decrypt($legacyCipher));
    }

    public function testEncryptInProductieZonderEncryptionKeyFaalt(): void
    {
        $this->setEnv('production', null, 'een-sterke-jwt-secret-voor-test-123456');
        $this->expectException(\RuntimeException::class);
        Crypto::encrypt('geheim');
    }

    public function testProdTemplateEnComposeEisenEncryptionKey(): void
    {
        $root = dirname(__DIR__, 2);
        $template = (string) file_get_contents($root . '/.env.prod.example');
        self::assertMatchesRegularExpression(
            '/ENCRYPTION_KEY[^\n]*\n|required[^\n]*ENCRYPTION_KEY|ENCRYPTION_KEY[^\n]*required/i',
            $template
        );
        self::assertStringNotContainsString('Optional, but if set they must be strong', $template);
        foreach (['docker-compose.prod.yml', 'docker-compose.demo.yml'] as $compose) {
            $source = (string) file_get_contents($root . '/' . $compose);
            self::assertStringContainsString('${ENCRYPTION_KEY:?', $source, $compose);
        }
        $config = (string) file_get_contents($root . '/src/Config/Config.php');
        self::assertStringContainsString('BootGuard::jwtSecret(', $config);
    }
}
