<?php

declare(strict_types=1);

namespace GaragePro\Tests\Unit;

use GaragePro\Controllers\BackupController;
use PHPUnit\Framework\TestCase;

/**
 * Backup step-up + integriteit: export/restore vereisen het
 * huidige wachtwoord, exports dragen een verifieerbare checksum,
 * mysqldump-backups een .sha256-sidecar met 0600.
 */
class BackupStepUpTest extends TestCase
{
    private function src(string $rel): string
    {
        return (string) file_get_contents(dirname(__DIR__, 2) . '/' . $rel);
    }

    public function testChecksumIsCanonicalAndDetectsTampering(): void
    {
        $tables = ['customers' => [['id' => 1, 'name' => 'A']], 'vehicles' => []];
        $manifest = [['path' => 'uploads/invoices/x.pdf', 'size' => 3, 'sha256' => 'abc']];
        $sum = BackupController::checksum($tables, $manifest);
        self::assertMatchesRegularExpression('/^sha256:[0-9a-f]{64}$/', $sum);

        // Sleutel-herordening door een client verandert niets.
        $reordered = ['vehicles' => [], 'customers' => [['name' => 'A', 'id' => 1]]];
        self::assertSame($sum, BackupController::checksum($reordered, $manifest));

        // Eén gewijzigde waarde = andere checksum.
        $tampered = $tables;
        $tampered['customers'][0]['name'] = 'B';
        self::assertNotSame($sum, BackupController::checksum($tampered, $manifest));
    }

    public function testRestoreExcludesGeneratedColumns(): void
    {
        // Export is SELECT * en bevat dus GENERATED-kolommen
        // (vin_normalized, invoice_lines.total, ...); restore mag
        // die niet invoegen, MariaDB herberekent ze.
        $init = $this->src('database/docker_init.sql');
        self::assertStringContainsString('GENERATED ALWAYS', $init);
        $backup = $this->src('src/Controllers/BackupController.php');
        self::assertStringContainsString("EXTRA NOT LIKE '%GENERATED%'", $backup);
    }

    public function testRestoreSetsCashbookTriggerBypassOnlyInRestore(): void
    {
        $migration = $this->src('database/migration_v47_restore_cashbook_trigger.sql');
        self::assertStringContainsString('@gp_restore', $migration);
        self::assertStringContainsString('trg_cashbook_no_delete', $migration);
        $backup = $this->src('src/Controllers/BackupController.php');
        self::assertStringContainsString('SET @gp_restore = 1', $backup);
        self::assertGreaterThanOrEqual(2, substr_count($backup, 'SET @gp_restore = 0'));
        $runner = $this->src('src/Core/MigrationRunner.php');
        self::assertStringContainsString('migration_v47_restore_cashbook_trigger.sql', $runner);
    }

    public function testExportAndRestoreRequireStepUp(): void
    {
        $backup = $this->src('src/Controllers/BackupController.php');
        self::assertSame(2, substr_count($backup, 'verifyCurrentPassword('));
        self::assertStringContainsString("'backup-export:'", $backup);
        self::assertStringContainsString("'backup-restore:'", $backup);
        self::assertStringContainsString('CHECKSUM_MISMATCH', $backup);
        self::assertStringContainsString('hash_equals($expected', $backup);
        self::assertStringContainsString("'row_counts'", $backup);

        // Export is POST met body, geen cacheerbare GET meer.
        $routes = $this->src('routes/users.php');
        self::assertStringContainsString(
            "\$router->post('/api/v1/backup', 'BackupController@export');",
            $routes
        );
        self::assertStringNotContainsString("get('/api/v1/backup'", $routes);

        // Frontend vraagt het wachtwoord en stuurt het mee.
        $js = $this->src('frontend/js/modules/instellingen.js');
        self::assertStringContainsString('backup-password', $js);
        self::assertStringContainsString('current_password: currentPassword', $js);
    }

    public function testMysqldumpBackupHasChecksumSidecarAnd0600(): void
    {
        $svc = $this->src('src/Services/AutomationService.php');
        self::assertStringContainsString("chmod(\$filepath, 0600)", $svc);
        self::assertStringContainsString("'.sha256'", $svc);
        self::assertStringContainsString("hash_file('sha256', \$filepath)", $svc);
    }
}
