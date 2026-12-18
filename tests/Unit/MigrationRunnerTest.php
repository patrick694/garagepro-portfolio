<?php

declare(strict_types=1);

namespace GaragePro\Tests\Unit;

use GaragePro\Core\MigrationRunner;
use PHPUnit\Framework\TestCase;

class MigrationRunnerTest extends TestCase
{
    public function testSortsNumericallyNotAlphabetically(): void
    {
        $files = [
            'migration_v32_refresh_tokens.sql',
            'migration_v10_data_integrity.sql',
            'migration_v3.sql',
            'migration_v9_missing_tables.sql',
            'migration_v19_workorder_indexes.sql',
            'migration_v19_rate_limits.sql',
        ];
        self::assertSame(
            [
                'migration_v3.sql',
                'migration_v9_missing_tables.sql',
                'migration_v10_data_integrity.sql',
                'migration_v19_rate_limits.sql',
                'migration_v19_workorder_indexes.sql',
                'migration_v32_refresh_tokens.sql',
            ],
            MigrationRunner::sortMigrationFiles($files)
        );
    }

    public function testVersionOf(): void
    {
        self::assertSame(32, MigrationRunner::versionOf('migration_v32_refresh_tokens.sql'));
        self::assertSame(3, MigrationRunner::versionOf('migration_v3.sql'));
        self::assertNull(MigrationRunner::versionOf('seed_demo.sql'));
    }

    public function testLegacyVersionMapsToFilename(): void
    {
        $known = ['migration_v3.sql', 'migration_v22_fix_role_enum.sql', 'migration_v32_refresh_tokens.sql'];
        self::assertSame(
            ['migration_v22_fix_role_enum.sql'],
            MigrationRunner::legacyVersionToFilenames('v22', $known)
        );
        // Onbekende legacy-versies blijven bewaard, verdwijnen niet stil
        self::assertSame(['legacy_v5'], MigrationRunner::legacyVersionToFilenames('v5', $known));
        self::assertSame(['legacy_foo'], MigrationRunner::legacyVersionToFilenames('foo', $known));
    }

    public function testLegacyVersionWithTwoFilesMapsToBoth(): void
    {
        $known = ['migration_v19_workorder_indexes.sql', 'migration_v19_rate_limits.sql'];
        self::assertSame(
            ['migration_v19_rate_limits.sql', 'migration_v19_workorder_indexes.sql'],
            MigrationRunner::legacyVersionToFilenames('v19', $known)
        );
    }

    public function testDockerInitMarksAllMigrationsApplied(): void
    {
        $init = (string) file_get_contents(dirname(__DIR__, 2) . '/database/docker_init.sql');
        // Canoniek schema, geen legacy version/description meer
        self::assertStringContainsString('`filename` varchar(255) NOT NULL', $init);
        self::assertStringNotContainsString('`version` varchar(50) NOT NULL', $init);
        foreach (glob(dirname(__DIR__, 2) . '/database/migration_*.sql') ?: [] as $file) {
            self::assertStringContainsString(
                "'" . basename($file) . "'",
                $init,
                basename($file) . ' ontbreekt als applied in docker_init'
            );
        }
    }
}
