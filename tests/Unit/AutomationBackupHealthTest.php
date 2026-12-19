<?php

declare(strict_types=1);

namespace GaragePro\Tests\Unit;

use PHPUnit\Framework\TestCase;

/**
 * BE-02/E2E-02 + BE-15 + health-ping: de dagelijkse cron-run
 * (AutomationController::runAll) moet de database-backup echt
 * bevatten, eerlijk skippen in DEMO_MODE, en de dev-healthcheck
 * mag geen cron-secret meer bevatten.
 */
final class AutomationBackupHealthTest extends TestCase
{
    private function source(string $rel): string
    {
        return (string) file_get_contents(dirname(__DIR__, 2) . '/' . $rel);
    }

    public function testRunAllBevatBackupTaak(): void
    {
        $controller = $this->source('src/Controllers/AutomationController.php');
        $runAll = substr(
            $controller,
            (int) strpos($controller, 'function runAll'),
            (int) strpos($controller, 'function keuringReminders')
                - (int) strpos($controller, 'function runAll')
        );
        // Samenstelling van de dagelijkse run: alle taken incl. backup.
        foreach (
            [
                'processReminders',
                'processOverdueInvoices',
                'processContractExpiry',
                'processLowStockAlerts',
                'processBackup',
                'processCleanup',
            ] as $task
        ) {
            self::assertStringContainsString($task, $runAll, "runAll mist {$task}");
        }
        self::assertStringContainsString("\$results['backup']", $runAll);
        self::assertStringContainsString('totalErrors', $runAll);
        // Demo: eerlijke skip met reden, geen backup-mutatie, geen fout.
        self::assertStringContainsString('DemoMode::enabled()', $runAll);
        self::assertStringContainsString("'skipped' => true", $runAll);
        self::assertStringContainsString('DEMO_MODE: backup uitgeschakeld', $runAll);
        // De service zelf blijft fail-closed in demo.
        self::assertStringContainsString(
            "DemoMode::assertNotDemo('Automatisering')",
            $this->source('src/Services/AutomationService.php')
        );
        // Cron-timeout ruim genoeg voor de dump (300s in de service).
        self::assertStringContainsString('--max-time 360', $this->source('cron-automation.sh'));
        // Docs-claim klopt met de code.
        $security = $this->source('docs/SECURITY.md');
        self::assertStringContainsString('tasks.backup', $security);
        self::assertStringContainsString('skipped: true', $security);
    }

    public function testDevHealthcheckZonderCronSecret(): void
    {
        $compose = $this->source('docker-compose.yml');
        self::assertStringNotContainsString('X-Cron-Key', $compose);
        self::assertStringContainsString(
            'curl -sf http://localhost/api/v1/health/ping',
            $compose
        );
        // Geen secret-interpolatie in de healthcheck-regel zelf
        // (CRON_SECRET als env voor de app blijft natuurlijk bestaan).
        foreach (explode("\n", $compose) as $line) {
            if (str_contains($line, 'curl -sf')) {
                self::assertStringNotContainsString('SECRET', $line);
            }
        }
    }

    public function testHealthPingSemantiek(): void
    {
        $health = $this->source('src/Controllers/HealthController.php');
        foreach (['db_ok', 'migrations_pending', "'degraded'", '503'] as $needle) {
            self::assertStringContainsString($needle, $health, $needle);
        }
        // Ping is alleen-lezen: maakt geen tracking-tabel aan en
        // lekt geen migratiebestandsnamen.
        $ping = substr(
            $health,
            (int) strpos($health, 'function ping'),
            (int) strpos($health, 'function check') - (int) strpos($health, 'function ping')
        );
        self::assertStringNotContainsString('CREATE TABLE', $ping);
        self::assertStringNotContainsString('new MigrationRunner', $ping);
        self::assertStringContainsString(
            'migrations_pending',
            $this->source('docs/SECURITY.md')
        );
        self::assertStringContainsString(
            'migrations_pending',
            $this->source('openapi.yaml')
        );
    }
}
