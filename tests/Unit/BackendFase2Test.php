<?php

declare(strict_types=1);

namespace GaragePro\Tests\Unit;

use GaragePro\Services\AutomationService;
use GaragePro\Services\JobQueue;
use PHPUnit\Framework\TestCase;

/**
 * Backend fase 2: tijdzone, retentie, rate-limit, demo-guard,
 * races, exports, GDPR, backup en config-hardening.
 */
class BackendFase2Test extends TestCase
{
    public function testJobQueueAvailableAtIsUtcAndDstProof(): void
    {
        // DST-overgang Europe/Brussels 2026-03-29 02:00 -> 03:00.
        $before = (int) strtotime('2026-03-29 00:30:00 UTC');
        $available = JobQueue::availableAt(3600, $before);
        self::assertSame('2026-03-29 01:30:00', $available);
        self::assertSame(
            3600,
            (int) strtotime($available . ' UTC') - $before,
            'delay is exact, ook over de DST-grens'
        );
        self::assertSame(gmdate('Y-m-d H:i:s', $before), JobQueue::availableAt(null, $before));
        $src = (string) file_get_contents(dirname(__DIR__, 2) . '/src/Services/JobQueue.php');
        self::assertSame(0, preg_match("/(?<!gm)date\\('Y-m-d H:i:s'/", $src));
        $db = (string) file_get_contents(dirname(__DIR__, 2) . '/src/Core/Database.php');
        self::assertStringContainsString("SET time_zone = '+00:00'", $db);
    }

    public function testAuditRetentionOutsideTwelveMonthCleanup(): void
    {
        $months = AutomationService::retentionMonths();
        self::assertSame(120, $months['garage_register_audit']);
        self::assertSame(120, $months['peppol_log']);
        self::assertSame(120, $months['invoice_emails']);
        self::assertSame(24, $months['security_audit_log']);
        self::assertSame(12, $months['notifications_log']);
        $src = (string) file_get_contents(
            dirname(__DIR__, 2) . '/src/Services/AutomationService.php'
        );
        self::assertStringNotContainsString('INTERVAL 12 MONTH)', $src);
    }

    public function testTrustedProxyXffResolution(): void
    {
        $r = \GaragePro\Utils\SecurityHelper::resolveClientIp(...);
        // Directe client: XFF wordt genegeerd (geen spoofing).
        self::assertSame('203.0.113.9', $r('203.0.113.9', '1.2.3.4', null, ['172.16.0.0/12']));
        // Achter vertrouwde sidecar: echte client uit XFF.
        self::assertSame('203.0.113.9', $r('172.18.0.5', '203.0.113.9', null, ['172.16.0.0/12']));
        // Client spoofte zelf een XFF-entry links van de echte hop.
        self::assertSame(
            '203.0.113.9',
            $r('172.18.0.5', '1.2.3.4, 203.0.113.9', null, ['172.16.0.0/12'])
        );
        // Twee vertrouwde hops.
        self::assertSame(
            '203.0.113.9',
            $r('172.18.0.5', '203.0.113.9, 172.18.0.6', null, ['172.16.0.0/12'])
        );
        // Kapotte keten: val terug op peer.
        self::assertSame('172.18.0.5', $r('172.18.0.5', 'geen-ip', null, ['172.16.0.0/12']));
        // Fail-closed alleen voor auth/portal/cron-callers.
        $auth = (string) file_get_contents(dirname(__DIR__, 2) . '/src/Controllers/AuthController.php');
        self::assertStringContainsString('failClosed: true', $auth);
        $cron = (string) file_get_contents(dirname(__DIR__, 2) . '/src/Core/Controller.php');
        self::assertStringContainsString('cron-fail:', $cron);
        self::assertStringContainsString('failClosed: true', $cron);
    }

    public function testUserGuardsLastAdminAndSelf(): void
    {
        $g = \GaragePro\Controllers\UserController::guardReason(...);
        self::assertNotNull($g(true, 'admin', true, 2, null, null, true), 'self delete');
        self::assertNotNull($g(false, 'admin', true, 0, 'monteur', null, false), 'last admin demote');
        self::assertNotNull($g(false, 'admin', true, 0, null, false, false), 'last admin deactivate');
        self::assertNotNull($g(false, 'admin', true, 0, null, null, true), 'last admin delete');
        self::assertNotNull($g(true, 'admin', true, 2, 'monteur', null, false), 'self demote');
        self::assertNull($g(false, 'admin', true, 1, 'monteur', null, false));
        self::assertNull($g(false, 'monteur', true, 0, null, null, true));
        $src = (string) file_get_contents(
            dirname(__DIR__, 2) . '/src/Controllers/UserController.php'
        );
        self::assertStringContainsString('revokeAllForUser', $src);
    }

    public function testDemoModeGuard(): void
    {
        $b = \GaragePro\Config\DemoMode::blockedReason(...);
        self::assertNotNull($b('POST', '/api/v1/users'));
        self::assertNotNull($b('DELETE', '/api/v1/users/3'));
        self::assertNull($b('GET', '/api/v1/users'));
        self::assertNotNull($b('POST', '/api/v1/auth/2fa/enable'));
        self::assertNull($b('POST', '/api/v1/auth/2fa/verify'), 'login-flow blijft werken');
        self::assertNotNull($b('POST', '/api/v1/backup'));
        self::assertNotNull($b('POST', '/api/v1/restore'));
        self::assertNotNull($b('POST', '/api/v1/migrations/run'));
        self::assertNotNull($b('GET', '/api/v1/migrations/status'), 'deny-by-default: gevoelige GET dicht');
        self::assertNotNull($b('PUT', '/api/v1/settings', ['iban']));
        self::assertNull($b('PUT', '/api/v1/settings', ['company_name']));
        self::assertNotNull($b('PUT', '/api/v1/peppol/settings', ['api_key']));
        self::assertNotNull($b('POST', '/api/v1/email/send'));
        self::assertNotNull($b('POST', '/api/v1/invoices/5/send'));
        // Normale flow blijft speelbaar.
        self::assertNull($b('POST', '/api/v1/workorders'));
        self::assertNull($b('POST', '/api/v1/invoices/from-workorder/5'));
        self::assertNull($b('PUT', '/api/v1/customers/5', ['name']));
        $me = (string) file_get_contents(
            dirname(__DIR__, 2) . '/src/Controllers/AuthController.php'
        );
        self::assertStringContainsString("'demo_mode'", $me);
        $demo = (string) file_get_contents(dirname(__DIR__, 2) . '/docker-compose.demo.yml');
        self::assertStringContainsString('DEMO_MODE: "true"', $demo);
        self::assertStringContainsString('172.16.0.0/12', $demo);
    }

    public function testPaymentLinkUsesFragment(): void
    {
        $src = (string) file_get_contents(
            dirname(__DIR__, 2) . '/src/Controllers/PublicPaymentController.php'
        );
        self::assertStringContainsString("'/betaal#token='", $src);
        self::assertStringNotContainsString("'/betaal/' .", $src);
    }

    public function testRaceGuardsAndCreditCap(): void
    {
        $cap = \GaragePro\Controllers\InvoiceController::creditCapExceeded(...);
        self::assertFalse($cap(121.0, 0.0, 121.0));
        self::assertTrue($cap(121.0, 121.0, 121.0), 'tweede volledige creditnota');
        self::assertTrue($cap(121.0, 60.0, 121.0));
        self::assertFalse($cap(121.0, 60.0, 61.0));
        $root = dirname(__DIR__, 2);
        $svc = (string) file_get_contents($root . '/src/Services/InvoiceService.php');
        self::assertStringContainsString('FOR UPDATE', $svc);
        $inv = (string) file_get_contents($root . '/src/Controllers/InvoiceController.php');
        self::assertStringContainsString('Factuur was al betaald', $inv);
        self::assertStringContainsString('CREDIT_LIMIT_EXCEEDED', $inv);
        $reg = (string) file_get_contents($root . '/src/Controllers/GarageRegisterController.php');
        self::assertStringContainsString("GET_LOCK('garage_register_seq'", $reg);
        $mig = (string) file_get_contents(
            $root . '/database/migration_v44_invoice_workorder_unique.sql'
        );
        self::assertStringContainsString('trg_invoices_one_active_bi', $mig);
        $parts = \GaragePro\Core\MigrationRunner::splitStatements($mig);
        self::assertGreaterThanOrEqual(4, count($parts));
        self::assertStringContainsString('CREATE TRIGGER', implode(' ', $parts));
    }

    public function testCsvFormulaInjectionAndHtmlEscape(): void
    {
        self::assertSame("'=2+2", \GaragePro\Utils\Csv::neutralize('=2+2'));
        self::assertSame("'+SUM(A1)", \GaragePro\Utils\Csv::neutralize('+SUM(A1)'));
        self::assertSame("'@cmd", \GaragePro\Utils\Csv::neutralize('@cmd'));
        self::assertSame('-12.50', \GaragePro\Utils\Csv::neutralize('-12.50'), 'getal blijft getal');
        self::assertSame('Factuur 2026', \GaragePro\Utils\Csv::neutralize('Factuur 2026'));
        self::assertSame('"a;""b"""', \GaragePro\Utils\Csv::cell('a;"b"'));
        $register = \GaragePro\Controllers\GarageRegisterController::toCsv([
            ['sequence_number' => 1, 'description' => '=HYPERLINK("x")'],
        ]);
        self::assertStringContainsString("'=HYPERLINK", $register);
        $ereport = \GaragePro\Services\EReportingService::toCsv([
            ['invoice_number' => '=cmd', 'type' => 'factuur'],
        ]);
        self::assertStringContainsString("'=cmd", $ereport);
        self::assertSame(
            '&lt;script&gt;&quot;x&quot;',
            \GaragePro\Utils\Html::e('<script>"x"')
        );
        self::assertSame('', \GaragePro\Utils\Html::e(null));
    }

    public function testBackupInventoryCoversAllTables(): void
    {
        $init = (string) file_get_contents(dirname(__DIR__, 2) . '/database/docker_init.sql');
        preg_match_all(
            '/CREATE TABLE(?: IF NOT EXISTS)? `?([a-z_0-9]+)`?/i',
            $init,
            $m
        );
        $all = array_unique($m[1]);
        $known = array_merge(
            \GaragePro\Controllers\BackupController::tables(),
            \GaragePro\Controllers\BackupController::excludedTables()
        );
        foreach ($all as $table) {
            self::assertContains(
                $table,
                $known,
                "tabel {$table} ontbreekt in backup-inventaris"
            );
        }
        self::assertContains(
            'workorder_inspections',
            \GaragePro\Controllers\BackupController::tables()
        );
        self::assertContains(
            'security_audit_log',
            \GaragePro\Controllers\BackupController::tables()
        );
    }

    public function testPhotoEndpointAndGdprHardening(): void
    {
        $root = dirname(__DIR__, 2);
        $routes = (string) file_get_contents($root . '/routes/workorders.php');
        self::assertStringContainsString('inspection/photos/{filename}', $routes);
        $ini = (string) file_get_contents($root . '/docker/garagepro.ini');
        self::assertStringContainsString('max_file_uploads = 20', $ini);
        $gdpr = (string) file_get_contents($root . '/src/Services/CustomerService.php');
        self::assertStringContainsString('customer_portal_accounts', $gdpr);
        self::assertStringContainsString('invite_token = NULL', $gdpr);
        self::assertStringNotContainsString("'original_name' =>", $gdpr);
        self::assertStringContainsString('10 jaar', $gdpr);
    }

    public function testBootGuardAndDeadCodeAndImportConfig(): void
    {
        $strong = [
            'APP_ENV' => 'production',
            'JWT_SECRET' => str_repeat('a', 40),
            'CRON_SECRET' => str_repeat('b', 20),
            'DB_PASSWORD' => 'sterk-wachtwoord',
            'ENCRYPTION_KEY' => base64_encode(str_repeat('k', 32)),
        ];
        \GaragePro\Config\BootGuard::assertProductionSecrets($strong);
        $this->expectNotToPerformAssertions();
    }

    public function testBootGuardRejectsShortSecretsButAllowsDemo(): void
    {
        $short = [
            'APP_ENV' => 'production',
            'JWT_SECRET' => 'kort',
            'CRON_SECRET' => str_repeat('b', 20),
            'DB_PASSWORD' => 'x',
            'ENCRYPTION_KEY' => base64_encode(str_repeat('k', 32)),
        ];
        try {
            \GaragePro\Config\BootGuard::assertProductionSecrets($short);
            self::fail('korte JWT moet falen in productie');
        } catch (\RuntimeException $e) {
            self::assertStringContainsString('JWT_SECRET', $e->getMessage());
        }
        // Demo-uitzondering expliciet (zwakke JWT/CRON toegestaan),
        // maar ENCRYPTION_KEY blijft verplicht, ook in de demo
        // (GP-062).
        \GaragePro\Config\BootGuard::assertProductionSecrets(
            $short + [
                'DEMO_MODE' => 'true',
                'ENCRYPTION_KEY' => base64_encode(str_repeat('k', 32)),
            ]
        );
        $root = dirname(__DIR__, 2);
        self::assertFileDoesNotExist($root . '/src/Adapters/AdapterFactory.php');
        self::assertFileDoesNotExist($root . '/src/Core/Container.php');
        self::assertFileDoesNotExist($root . '/database/schema_v1_DEPRECATED.sql');
        $docker = (string) file_get_contents($root . '/Dockerfile');
        self::assertStringContainsString('poppler-utils', $docker);
        $import = (string) file_get_contents(
            $root . '/src/Controllers/ImportIncomingController.php'
        );
        self::assertStringContainsString('NOT_IMPLEMENTED', $import);
        self::assertStringNotContainsString('/path/to/', $import);
    }
}
