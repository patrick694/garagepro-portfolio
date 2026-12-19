<?php

declare(strict_types=1);

namespace GaragePro\Tests\Unit;

use GaragePro\Config\BootGuard;
use PHPUnit\Framework\TestCase;

/**
 * BE-01/E2E-01 mitigatie: echte productie (APP_ENV=production,
 * geen DEMO_MODE) mag nooit inloggen met de publiek bekende
 * demo-login; must_change_password wordt daar afgedwongen met
 * een restricted sessie. Dev/demo blijven werken.
 */
final class ProductionAuthGuardTest extends TestCase
{
    private function source(string $rel): string
    {
        return (string) file_get_contents(dirname(__DIR__, 2) . '/' . $rel);
    }

    public function testDemoLoginGeblokkeerdInEchteProductie(): void
    {
        $prod = ['APP_ENV' => 'production', 'DEMO_MODE' => 'false'];
        self::assertTrue(BootGuard::isRealProduction($prod));
        self::assertTrue(BootGuard::demoCredentialBlocked($prod, 'demo1234'));
        self::assertFalse(BootGuard::demoCredentialBlocked($prod, 'EenSterkWachtwoord1'));

        // Publieke demo (production + DEMO_MODE) en dev: blijft werken.
        foreach (
            [
                ['APP_ENV' => 'production', 'DEMO_MODE' => 'true'],
                ['APP_ENV' => 'production', 'DEMO_MODE' => '1'],
                ['APP_ENV' => 'development', 'DEMO_MODE' => 'false'],
                ['APP_ENV' => 'testing'],
            ] as $env
        ) {
            self::assertFalse(BootGuard::isRealProduction($env), (string) json_encode($env));
            self::assertFalse(
                BootGuard::demoCredentialBlocked($env, 'demo1234'),
                (string) json_encode($env)
            );
        }
    }

    public function testMustChangeAlleenAfdwingenInEchteProductie(): void
    {
        self::assertTrue(BootGuard::passwordChangeRequired(
            ['APP_ENV' => 'production', 'DEMO_MODE' => 'false'],
            true
        ));
        self::assertFalse(BootGuard::passwordChangeRequired(
            ['APP_ENV' => 'production', 'DEMO_MODE' => 'true'],
            true
        ));
        self::assertFalse(BootGuard::passwordChangeRequired(
            ['APP_ENV' => 'development'],
            true
        ));
        self::assertFalse(BootGuard::passwordChangeRequired(
            ['APP_ENV' => 'production'],
            false
        ));
    }

    public function testLoginEnMiddlewareBedrading(): void
    {
        $auth = $this->source('src/Controllers/AuthController.php');
        self::assertStringContainsString('demoCredentialBlocked', $auth);
        self::assertStringContainsString('DEMO_CREDENTIALS_BLOCKED', $auth);
        self::assertStringContainsString('must_change_password', $auth);
        self::assertStringContainsString('function changePassword', $auth);
        self::assertStringContainsString('PASSWORD_CHANGE_REQUIRED', $auth);

        // GP-053: middleware én Controller-fallback delen
        // StaffAuthenticator (token_version + must-change).
        $middleware = $this->source('src/Middleware/AuthMiddleware.php');
        self::assertStringContainsString('StaffAuthenticator', $middleware);
        $authenticator = $this->source('src/Core/StaffAuthenticator.php');
        self::assertStringContainsString('passwordChangeRequired', $authenticator);
        self::assertStringContainsString('token_version', $authenticator);
        self::assertStringContainsString('/api/v1/auth/change-password', $authenticator);
        self::assertStringContainsString('/api/v1/auth/me', $authenticator);
        self::assertStringContainsString(
            'StaffAuthenticator',
            $this->source('src/Core/Controller.php')
        );

        self::assertStringContainsString(
            "post('/api/v1/auth/change-password'",
            $this->source('routes/auth.php')
        );
        // Demo: wachtwoord wijzigen blijft geblokkeerd (niet allowlisted).
        self::assertStringNotContainsString(
            'POST /api/v1/auth/change-password',
            $this->source('src/Config/DemoMode.php')
        );
    }

    public function testMigratieV46EnSeed(): void
    {
        $migration = $this->source('database/migration_v46_must_change_password.sql');
        self::assertStringContainsString('must_change_password', $migration);
        self::assertStringContainsString('admin@garagepro.local', $migration);
        $init = $this->source('database/docker_init.sql');
        self::assertStringContainsString('migration_v46_must_change_password.sql', $init);
        self::assertStringContainsString(
            'must_change_password',
            $this->source('database/seed_demo.sql')
        );
        self::assertStringContainsString(
            'migration_v46_must_change_password.sql',
            $this->source('src/Core/MigrationRunner.php')
        );
    }

    public function testProductieComposeVeilig(): void
    {
        $compose = $this->source('docker-compose.prod.yml');
        self::assertStringContainsString('APP_ENV: production', $compose);
        self::assertStringContainsString('DEMO_MODE: "false"', $compose);
        // Sterke secrets vereist, geen demo-defaults.
        foreach (['DB_PASSWORD', 'MYSQL_ROOT_PASSWORD', 'JWT_SECRET', 'CRON_SECRET'] as $key) {
            self::assertStringContainsString('${' . $key . ':?', $compose, $key);
        }
        self::assertStringNotContainsString('demo1234', $compose);
        // Geen demo-poorten, alleen loopback.
        self::assertStringNotContainsString('8099', $compose);
        self::assertStringNotContainsString('8100', $compose);
        self::assertStringContainsString('127.0.0.1:${APP_PORT:-8080}:80', $compose);
        self::assertStringContainsString('/api/v1/health/ping', $compose);
        self::assertStringNotContainsString('X-Cron-Key', $compose);
        // Volumes + hardening zoals dev/demo.
        foreach (
            ['uploads:/var/www/html/uploads', 'backups:/var/www/html/backups',
                  'logs:/var/www/html/logs', 'cap_drop: [ALL]',
                  'no-new-privileges:true'] as $needle
        ) {
            self::assertStringContainsString($needle, $compose, $needle);
        }
        // Docs: demo-seed/admin moet gewijzigd worden.
        $security = $this->source('docs/SECURITY.md');
        self::assertStringContainsString('docker-compose.prod.yml', $security);
        self::assertStringContainsString('DEMO_CREDENTIALS_BLOCKED', $security);
        self::assertStringContainsString('must_change_password', $security);
    }
}
