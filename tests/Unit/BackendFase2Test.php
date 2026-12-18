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
}
