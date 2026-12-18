<?php

declare(strict_types=1);

namespace GaragePro\Tests\Unit;

use GaragePro\Controllers\BackupController;
use PHPUnit\Framework\TestCase;

class BackupControllerTest extends TestCase
{
    public function testBackupCoversBusinessTablesButNotSecrets(): void
    {
        $tables = BackupController::tables();
        foreach (
            [
                'customers', 'invoices', 'workorders', 'coda_transactions',
                'company_settings', 'workorder_status_history', 'workorder_revisions',
                'customer_approvals', 'invoice_emails', 'notifications',
                'peppol_settings', 'sepay_transactions', 'status_definitions',
            ] as $expected
        ) {
            self::assertContains($expected, $tables, "backup mist {$expected}");
        }
        foreach (
            [
                'users', 'customer_portal_accounts', 'google_calendar_tokens',
                'refresh_tokens', 'token_blacklist', 'rate_limits', 'jobs',
                'schema_migrations',
            ] as $excluded
        ) {
            self::assertNotContains($excluded, $tables, "backup mag {$excluded} niet bevatten");
        }
        self::assertSame($tables, array_values(array_unique($tables)), 'geen dubbele tabellen');
    }

    public function testMaskRowMasksSecretFieldsOnly(): void
    {
        $row = BackupController::maskRow('supplier_credentials', [
            'id' => 1,
            'api_key' => 'geheim',
            'password' => 'geheim2',
            'auth_token' => null,
            'username' => 'leverancier-login',
        ]);
        self::assertSame('[masked]', $row['api_key']);
        self::assertSame('[masked]', $row['password']);
        self::assertNull($row['auth_token']);
        self::assertSame('leverancier-login', $row['username']);

        $peppol = BackupController::maskRow('peppol_settings', ['id' => 1, 'api_key' => 'x', 'iban' => 'BE00']);
        self::assertSame('[masked]', $peppol['api_key']);
        self::assertSame('BE00', $peppol['iban']);

        $codaSecret = BackupController::maskRow('coda_settings', [
            'setting_key' => 'api_token',
            'setting_value' => 'geheim',
        ]);
        self::assertSame('[masked]', $codaSecret['setting_value']);
        $codaPlain = BackupController::maskRow('coda_settings', [
            'setting_key' => 'auto_reconcile',
            'setting_value' => '1',
        ]);
        self::assertSame('1', $codaPlain['setting_value']);
    }

    public function testSanitizeRestoreRowDropsUnknownAndPreservesMasked(): void
    {
        $clean = BackupController::sanitizeRestoreRow(
            ['id' => 1, 'api_key' => '[masked]', 'onbekend' => 'x', 'username' => 'login'],
            ['id', 'api_key', 'username'],
            ['id' => 1, 'api_key' => 'echte-sleutel', 'username' => 'oud']
        );
        self::assertSame(
            ['id' => 1, 'api_key' => 'echte-sleutel', 'username' => 'login'],
            $clean
        );

        // Zonder bestaande rij wordt het gemaskeerde veld weggelaten,
        // nooit als letterlijke '[masked]' opgeslagen.
        $clean2 = BackupController::sanitizeRestoreRow(
            ['id' => 2, 'api_key' => '[masked]'],
            ['id', 'api_key']
        );
        self::assertSame(['id' => 2], $clean2);
    }

    public function testRestoreIsAtomicInSource(): void
    {
        $code = (string) file_get_contents(
            dirname(__DIR__, 2) . '/src/Controllers/BackupController.php'
        );
        self::assertStringContainsString('RESTORE_FAILED', $code);
        self::assertStringContainsString('Database::rollback()', $code);
        self::assertStringContainsString('information_schema.COLUMNS', $code);
    }
}
