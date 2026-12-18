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
}
