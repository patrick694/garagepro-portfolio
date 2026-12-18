<?php

declare(strict_types=1);

namespace GaragePro\Tests\Unit;

use GaragePro\Config\BootGuard;
use GaragePro\Config\Permissions;
use GaragePro\Core\Request;
use GaragePro\Core\Router;
use GaragePro\Services\RefreshTokenService;
use GaragePro\Utils\Crypto;
use PDO;
use PHPUnit\Framework\TestCase;

class AuditV2Batch5Test extends TestCase
{
    private function src(string $rel): string
    {
        return (string) file_get_contents(dirname(__DIR__, 2) . '/' . $rel);
    }

    public function testSearchRoleBoundariesViaMatrix(): void
    {
        // Monteur: geen facturen; boekhouding: geen WO/order/voertuig
        self::assertFalse(Permissions::check('invoice', 'index', 'monteur'));
        self::assertTrue(Permissions::check('workorder', 'index', 'monteur'));
        self::assertFalse(Permissions::check('workorder', 'index', 'boekhouding'));
        self::assertFalse(Permissions::check('order', 'index', 'boekhouding'));
        self::assertFalse(Permissions::check('vehicle', 'index', 'boekhouding'));
        self::assertTrue(Permissions::check('invoice', 'index', 'boekhouding'));
        $code = $this->src('src/Controllers/SearchController.php');
        self::assertStringContainsString("max(1, min(20,", $code);
        self::assertStringContainsString("can(\$role, 'invoice')", $code);
    }

    public function testNotificationAndGooglePermissions(): void
    {
        self::assertFalse(Permissions::check('notification', 'log', 'receptie'));
        self::assertTrue(Permissions::check('notification', 'log', 'admin'));
        self::assertTrue(Permissions::check('notification', 'history', 'boekhouding'));
        self::assertFalse(Permissions::check('notification', 'history', 'monteur'));
        self::assertTrue(Permissions::check('notification', 'werkorder_status', 'receptie'));
        self::assertFalse(Permissions::check('notification', 'werkorder_status', 'monteur'));
        self::assertTrue(Permissions::check('google', 'sync', 'receptie'));
        self::assertFalse(Permissions::check('google', 'sync', 'monteur'));
        self::assertFalse(Permissions::check('google', 'status', 'boekhouding'));
        self::assertStringNotContainsString(
            'requireAuth()',
            $this->src('src/Controllers/GoogleCalendarController.php')
        );
        self::assertStringNotContainsString(
            'requireAuth()',
            $this->src('src/Controllers/NotificationController.php')
        );
    }

    public function testCarpassSettingsNotForMonteurAutocompleteEmployeesReceptie(): void
    {
        self::assertFalse(Permissions::check('carpass', 'getSettings', 'monteur'));
        self::assertFalse(Permissions::check('carpass', 'updateSettings', 'monteur'));
        self::assertFalse(Permissions::check('carpass', 'testConnection', 'monteur'));
        self::assertTrue(Permissions::check('carpass', 'submit', 'monteur'));
        self::assertTrue(Permissions::check('employee', 'index', 'receptie'));
        $code = $this->src('src/Controllers/AutocompleteController.php');
        self::assertStringContainsString("requirePermission('employee', 'index')", $code);
    }

    public function testCronKeyHashEqualsAndRateLimit(): void
    {
        $code = $this->src('src/Core/Controller.php');
        self::assertStringContainsString('hash_equals($expectedKey, $cronKey)', $code);
        self::assertStringContainsString('cron-fail:', $code);
        foreach (['AutomationController', 'NotificationController', 'JobWorkerController'] as $c) {
            self::assertStringContainsString(
                'verifyCronOrAdmin()',
                $this->src("src/Controllers/{$c}.php"),
                $c
            );
        }
    }

    public function testAllParamCapped(): void
    {
        self::assertStringNotContainsString('999999', $this->src('src/Controllers/OrderController.php'));
        self::assertStringContainsString('ALL_CAP = 1000', $this->src('src/Core/Repository.php'));
        self::assertStringContainsString("' LIMIT 1000'", $this->src('src/Services/InvoiceService.php'));
        self::assertStringContainsString("' LIMIT 1000'", $this->src('src/Services/WorkorderService.php'));
        self::assertStringContainsString('LIMIT 1000', $this->src('src/Controllers/CashbookController.php'));
    }

    public function testPortalMiddlewareDbCheckAndLoginHardening(): void
    {
        $mw = $this->src('src/Middleware/CustomerPortalMiddleware.php');
        self::assertStringContainsString('customer_portal_accounts', $mw);
        self::assertStringContainsString('cpa.is_active = 1', $mw);
        $auth = $this->src('src/Controllers/CustomerPortalAuthController.php');
        self::assertStringContainsString('portal_login-email:', $auth);
        self::assertStringContainsString('portal_activate:', $auth);
        self::assertStringContainsString('portal_reset:', $auth);
    }

    public function testCryptoNoHardcodedFallback(): void
    {
        self::assertStringNotContainsString('garagepro-dev-secret', $this->src('src/Utils/Crypto.php'));
        $enc = $_ENV['ENCRYPTION_KEY'] ?? null;
        $jwt = $_ENV['JWT_SECRET'] ?? null;
        unset($_ENV['ENCRYPTION_KEY'], $_ENV['JWT_SECRET']);
        try {
            self::assertSame('plain', Crypto::decrypt('plain'));
            $this->expectException(\RuntimeException::class);
            Crypto::encrypt('geheim');
        } finally {
            if ($enc !== null) {
                $_ENV['ENCRYPTION_KEY'] = $enc;
            }
            if ($jwt !== null) {
                $_ENV['JWT_SECRET'] = $jwt;
            }
        }
    }

    public function testPassEnvCoversAllEnvKeys(): void
    {
        $conf = $this->src('docker/000-default.conf');
        foreach (
            ['ENCRYPTION_KEY', 'TRUSTED_PROXIES', 'JWT_EXPIRATION', 'MAIL_DRIVER',
             'MAIL_HOST', 'MAIL_PORT', 'MAIL_USERNAME', 'MAIL_PASSWORD',
             'MAIL_FROM_ADDRESS', 'MAIL_FROM_NAME'] as $key
        ) {
            self::assertMatchesRegularExpression('/PassEnv[^\\n]*' . $key . '/', $conf, $key);
        }
    }

    public function testBootGuardDemoSecretsProduction(): void
    {
        BootGuard::assertProductionSecrets([
            'APP_ENV' => 'development', 'JWT_SECRET' => 'demo-secret-voorbeeld',
        ]);
        BootGuard::assertProductionSecrets([
            'APP_ENV' => 'production',
            'JWT_SECRET' => str_repeat('a1', 32),
            'DB_PASSWORD' => str_repeat('b2', 16),
            'CRON_SECRET' => str_repeat('c3', 16),
        ]);
        $this->expectException(\RuntimeException::class);
        BootGuard::assertProductionSecrets([
            'APP_ENV' => 'production', 'JWT_SECRET' => 'demo-secret-voorbeeld',
        ]);
    }

    public function testBootGuardMissingJwtProduction(): void
    {
        $this->expectException(\RuntimeException::class);
        BootGuard::assertProductionSecrets(['APP_ENV' => 'production']);
    }

    public function testRefreshAbsoluteCap(): void
    {
        $db = new PDO('sqlite::memory:');
        $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $db->exec(
            'CREATE TABLE refresh_tokens (
                id INTEGER PRIMARY KEY AUTOINCREMENT, user_id INTEGER NOT NULL,
                token_hash CHAR(64) NOT NULL UNIQUE, family_id VARCHAR(64) NOT NULL,
                expires_at DATETIME NOT NULL, revoked_at DATETIME NULL,
                replaced_by INTEGER NULL, user_agent VARCHAR(255) NULL,
                ip_address VARCHAR(45) NULL, created_at DATETIME NOT NULL)'
        );
        $svc = new RefreshTokenService($db);

        // Family ouder dan 90 dagen: expired, ook al is sliding expiry vers
        $old = $svc->issue(1);
        $db->exec("UPDATE refresh_tokens SET created_at = datetime('now', '-91 days')");
        self::assertSame('expired', $svc->rotate($old['token'])['status']);

        // Family van 89 dagen: rotatie mag, maar expiry kapt op dag 90
        $near = $svc->issue(1);
        $db->exec(
            "UPDATE refresh_tokens SET created_at = datetime('now', '-89 days') "
            . "WHERE family_id = '" . $near['family_id'] . "'"
        );
        $rotated = $svc->rotate($near['token']);
        self::assertSame('ok', $rotated['status']);
        self::assertLessThan(time() + 2 * 86400, strtotime((string) ($rotated['expires_at'] ?? '')));
    }

    public function testBackupSettingsAndUploadGuardsInSource(): void
    {
        $backup = $this->src('src/Controllers/BackupController.php');
        self::assertStringContainsString("handleInternalError('Backup export error'", $backup);
        self::assertStringContainsString("handleInternalError('Restore error'", $backup);
        $settings = $this->src('src/Controllers/SettingsController.php');
        self::assertStringContainsString('array_intersect_key($row, array_flip(self::ALLOWED))', $settings);
        self::assertStringContainsString('array_map(static fn(string $col): string => "`{$col}`", $allowedColumns)', $settings);
        $import = $this->src('src/Controllers/ImportController.php');
        self::assertStringContainsString('is_uploaded_file', $import);
        self::assertStringContainsString('random_bytes(8)', $import);
        self::assertStringContainsString('allowedMimeByExt', $import);
        $coda = $this->src('src/Controllers/CodaController.php');
        self::assertStringContainsString('is_uploaded_file', $coda);
        self::assertStringContainsString('strlen($content) > 10 * 1024 * 1024', $coda);
    }

    public function testRouterTypeErrorIs422(): void
    {
        $_SERVER['REQUEST_METHOD'] = 'POST';
        $_SERVER['REQUEST_URI'] = '/api/v1/auth/login';
        $router = new Router();
        $router->post('/api/v1/auth/login', static function (): void {
            throw new \TypeError('array given');
        });
        $response = $router->dispatch(new Request());
        self::assertSame(422, $response->getStatusCode());
    }
}
