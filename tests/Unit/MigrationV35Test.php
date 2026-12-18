<?php

declare(strict_types=1);

namespace GaragePro\Tests\Unit;

use PHPUnit\Framework\TestCase;

class MigrationV35Test extends TestCase
{
    private function src(string $rel): string
    {
        return (string) file_get_contents(dirname(__DIR__, 2) . '/' . $rel);
    }

    public function testMigrationAndDockerInitAligned(): void
    {
        $migration = $this->src('database/migration_v35_data_integrity.sql');
        $init = $this->src('database/docker_init.sql');

        foreach (
            [
                'chk_wol_quantity', 'chk_wol_vat', 'chk_il_quantity', 'chk_il_vat',
                'chk_oi_quantity', 'chk_oi_received', 'chk_stock_quantity',
                'chk_stock_vat', 'chk_cashbook_amount', 'chk_time_nonnegative',
                'chk_vehicle_mileage',
            ] as $constraint
        ) {
            self::assertStringContainsString($constraint, $migration);
            self::assertStringContainsString($constraint, $init, "docker_init mist {$constraint}");
        }
        self::assertStringContainsString('migration_v35_data_integrity.sql', $init);
        self::assertStringContainsString(
            "'migration_v35_data_integrity.sql' => ['constraint', 'workorder_lines', 'chk_wol_quantity']",
            $this->src('src/Core/MigrationRunner.php')
        );
        // Dubbele indexen zijn uit docker_init verwijderd.
        self::assertStringNotContainsString('KEY `idx_inv_customer_id`', $init);
        self::assertStringNotContainsString('KEY `idx_workorders_status_created`', $init);
        self::assertStringContainsString('DROP INDEX IF EXISTS idx_inv_customer_id', $migration);
        // Idempotent toepasbaar op bestaande DB's.
        self::assertStringContainsString('ADD CONSTRAINT IF NOT EXISTS', $migration);
    }
}
