<?php

declare(strict_types=1);

namespace GaragePro\Core;

/**
 * Migration Runner — tracks and applies SQL migrations sequentially.
 *
 * Eén canoniek tracking-schema (overal: docker_init, migratiebestanden, runner):
 *   schema_migrations(id, filename UNIQUE, applied_at, checksum, execution_time_ms)
 *
 * Bestaande DB's met het oude (version, description, ...) schema worden bij
 * eerste gebruik geconverteerd: version 'vN' wordt gemapt op het/de
 * migratiebestand(en) met dat nummer. Een bestaande DB zonder enige tracking
 * (oude docker_init zonder applied-rijen) wordt gebootstrapt via schema-
 * markers: alleen migraties waarvan het resultaat aantoonbaar aanwezig is
 * worden als applied gemarkeerd, de rest blijft pending (bv. v32 op een
 * pre-v32 DB, zodat login/refresh weer werkt na runPending).
 *
 * Migration files: database/migration_v<N>_*.sql, numeriek gesorteerd.
 */
class MigrationRunner
{
    private Logger $logger;
    private string $migrationsDir;

    /**
     * Schema-markers per migratiebestand voor bootstrap van bestaande DB's
     * zonder tracking. Formaat: [type, tabel, naam] met type table|column|
     * index|constraint, [column_contains, tabel, kolom, substring]
     * [trigger_contains, tabel, trigger, substring]
     * of [table_collation, tabel, collation].
     *
     * @var array<string, array<int, string>>
     */
    private const MARKERS = [
        'migration_v3.sql' => ['table', 'users', ''],
        'migration_v4_google_calendar.sql' => ['table', 'google_calendar_tokens', ''],
        'migration_v9_missing_tables.sql' => ['table', 'peppol_log', ''],
        'migration_v10_data_integrity.sql' => ['column', 'invoices', 'deleted_at'],
        'migration_v11_company_settings.sql' => ['table', 'company_settings', ''],
        'migration_v12_gdpr_columns.sql' => ['column', 'customers', 'gdpr_erased_at'],
        'migration_v13_customer_portal.sql' => ['table', 'customer_portal_accounts', ''],
        'migration_v14_coda_bank_import.sql' => ['table', 'coda_files', ''],
        'migration_v15_foreign_keys.sql' => ['constraint', 'workorder_lines', 'fk_workorder_lines_workorder'],
        'migration_v16_notifications_email.sql' => ['table', 'notifications', ''],
        'migration_v17_bidirectional_workflow.sql' => ['table', 'workorder_revisions', ''],
        'migration_v18_job_queue.sql' => ['table', 'jobs', ''],
        'migration_v19_rate_limits.sql' => ['table', 'rate_limits', ''],
        'migration_v19_workorder_indexes.sql' => ['index', 'workorders', 'idx_status_created'],
        'migration_v20_inkoop_schema.sql' => ['column', 'order_items', 'workorder_line_id'],
        'migration_v21_performance_indexes.sql' => ['index', 'workorders', 'idx_workorders_status_created'],
        'migration_v22_fix_role_enum.sql' => ['column_contains', 'users', 'role', 'boekhouding'],
        'migration_v23_customer_number.sql' => ['column', 'customers', 'customer_number'],
        'migration_v24_keurings_datum.sql' => ['column', 'vehicles', 'keurings_datum'],
        'migration_v25_missing_columns.sql' => ['column', 'workorder_lines', 'from_stock'],
        'migration_v26_invoice_enum.sql' => ['column_contains', 'invoices', 'payment_status', 'deels_betaald'],
        'migration_v27_order_status.sql' => ['column_contains', 'orders', 'status', 'PARTIALLY_DELIVERED'],
        'migration_v28_missing_tables.sql' => ['column', 'invoices', 'peppol_status'],
        'migration_v29_stock_link.sql' => ['column', 'workorder_lines', 'stock_item_id'],
        'migration_v30_p2_settings.sql' => ['column', 'company_settings', 'legal_name'],
        'migration_v31_settings_tables.sql' => ['table', 'peppol_settings', ''],
        'migration_v32_refresh_tokens.sql' => ['table', 'refresh_tokens', ''],
        'migration_v33_revision_transitions.sql' => ['column_contains', 'status_definitions', 'can_transition_to', 'WAITING_APPROVAL'],
        'migration_v34_batch6.sql' => ['column', 'company_settings', 'labor_rate'],
        'migration_v35_data_integrity.sql' => ['constraint', 'workorder_lines', 'chk_wol_quantity'],
        'migration_v36_coda_cashbook_unique.sql' => ['index', 'coda_transactions', 'uq_coda_cashbook_entry'],
        'migration_v37_notifications_deleted_at.sql' => ['column', 'notifications', 'deleted_at'],
        'migration_v38_status_definitions_collation.sql' => ['table_collation', 'status_definitions', 'utf8mb4_unicode_ci'],
        'migration_v39_belgian_legislation.sql' => ['table', 'incoming_invoices', ''],
        'migration_v40_workorder_inspections.sql' => ['table', 'workorder_inspections', ''],
        'migration_v41_remaining_points.sql' => ['table', 'user_two_factor', ''],
        'migration_v42_vin_chassis.sql' => ['index', 'vehicles', 'uk_vehicles_vin_active'],
        'migration_v43_vin_register_fix.sql' => ['index', 'garage_register', 'idx_gr_chassis_plate'],
        'migration_v44_invoice_workorder_unique.sql' => ['trigger', 'invoices', 'trg_invoices_one_active_bi'],
        'migration_v45_auth_hardening.sql' => ['table', 'google_oauth_states', ''],
        'migration_v46_must_change_password.sql' => ['column', 'users', 'must_change_password'],
        'migration_v47_restore_cashbook_trigger.sql' => ['trigger_contains', 'cashbook_entries', 'trg_cashbook_no_delete', '@gp_restore'],
        'migration_v48_invoice_null_hardening.sql' => ['constraint', 'invoices', 'chk_invoices_due_date'],
        'migration_v49_peppol_buyer_reference.sql' => ['column', 'invoices', 'buyer_reference'],
        'migration_v50_carpass_idempotency.sql' => ['index', 'carpass_observations', 'uq_carpass_active_workorder'],
        'migration_v51_delivered_status.sql' => ['column', 'workorders', 'delivered_at'],
    ];

    public function __construct(?Logger $logger = null, ?string $migrationsDir = null)
    {
        $this->logger = $logger ?? new Logger();
        $this->migrationsDir = $migrationsDir ?? dirname(__DIR__, 2) . '/database';
    }

    /** Numeriek versienummer uit een migratiebestandsnaam (v10 > v9). */
    public static function versionOf(string $filename): ?int
    {
        if (preg_match('/migration_v(\d+)/', $filename, $m) === 1) {
            return (int) $m[1];
        }
        return null;
    }

    /**
     * Sorteer migratiebestanden numeriek op versie, daarna op naam
     * (twee v19-bestanden blijven deterministisch geordend).
     *
     * @param string[] $filenames
     * @return string[]
     */
    public static function sortMigrationFiles(array $filenames): array
    {
        usort($filenames, static function (string $a, string $b): int {
            $va = self::versionOf(basename($a)) ?? PHP_INT_MAX;
            $vb = self::versionOf(basename($b)) ?? PHP_INT_MAX;
            return $va !== $vb ? $va <=> $vb : strcmp(basename($a), basename($b));
        });
        return $filenames;
    }

    /**
     * Map een legacy version-waarde ('v22') op de bijbehorende
     * migratiebestanden. Onbekende versies blijven als legacy-rij bewaard.
     *
     * @param string[] $filenames alle bekende migratiebestanden (basenames)
     * @return string[]
     */
    public static function legacyVersionToFilenames(string $version, array $filenames): array
    {
        if (preg_match('/^v(\d+)$/', trim($version), $m) !== 1) {
            return ['legacy_' . trim($version)];
        }
        $num = (int) $m[1];
        $matches = array_values(array_filter(
            $filenames,
            static fn(string $f): bool => self::versionOf($f) === $num
        ));
        return $matches !== [] ? self::sortMigrationFiles($matches) : ['legacy_v' . $num];
    }

    private function createCanonicalTable(string $table = 'schema_migrations'): void
    {
        Database::execute("
            CREATE TABLE IF NOT EXISTS {$table} (
                id INT PRIMARY KEY AUTO_INCREMENT,
                filename VARCHAR(255) NOT NULL UNIQUE,
                applied_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                checksum VARCHAR(64),
                execution_time_ms INT DEFAULT 0,
                INDEX idx_filename (filename)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");
    }

    /** @return string[] kolomnamen van schema_migrations (leeg = tabel bestaat niet) */
    private function trackingColumns(): array
    {
        $rows = Database::fetchAll(
            "SELECT COLUMN_NAME AS c FROM INFORMATION_SCHEMA.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'schema_migrations'"
        );
        return array_column($rows, 'c');
    }

    /**
     * Zorg dat het canonieke schema bestaat; converteer het legacy
     * (version, description) schema indien aanwezig.
     */
    private function ensureTable(): void
    {
        $columns = $this->trackingColumns();
        if ($columns === []) {
            $this->createCanonicalTable();
            return;
        }
        if (in_array('filename', $columns, true)) {
            return; // al canoniek
        }

        // Legacy schema: lees oude rijen, bouw canoniek opnieuw op.
        $legacyRows = Database::fetchAll(
            'SELECT version, applied_at, checksum FROM schema_migrations ORDER BY applied_at, version'
        );
        $known = array_map('basename', $this->getMigrationFiles());

        Database::execute('DROP TABLE IF EXISTS schema_migrations_new');
        $this->createCanonicalTable('schema_migrations_new');
        foreach ($legacyRows as $row) {
            foreach (self::legacyVersionToFilenames((string) $row['version'], $known) as $filename) {
                Database::execute(
                    'INSERT IGNORE INTO schema_migrations_new (filename, applied_at, checksum, execution_time_ms)
                     VALUES (?, COALESCE(?, CURRENT_TIMESTAMP), ?, 0)',
                    [$filename, $row['applied_at'] ?? null, $row['checksum'] ?? null]
                );
            }
        }
        Database::execute('DROP TABLE schema_migrations');
        Database::execute('RENAME TABLE schema_migrations_new TO schema_migrations');
        $this->logger->info('schema_migrations geconverteerd naar canoniek schema', [
            'legacy_rows' => count($legacyRows),
        ]);
    }

    /** @return string[] volledige paden, numeriek gesorteerd */
    private function getMigrationFiles(): array
    {
        $files = glob($this->migrationsDir . '/migration_*.sql') ?: [];
        return self::sortMigrationFiles($files);
    }

    /** @return string[] */
    private function getApplied(): array
    {
        $rows = Database::fetchAll('SELECT filename FROM schema_migrations ORDER BY id');
        return array_column($rows, 'filename');
    }

    private function tableExists(string $table): bool
    {
        $row = Database::fetchOne(
            'SELECT COUNT(*) AS c FROM INFORMATION_SCHEMA.TABLES
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?',
            [$table]
        );
        return (int) ($row['c'] ?? 0) > 0;
    }

    /** @param array<int, string> $marker */
    private function markerPresent(array $marker): bool
    {
        [$type, $table, $name] = [$marker[0], $marker[1], $marker[2] ?? ''];
        $queries = [
            'table' => [
                'SELECT COUNT(*) AS c FROM INFORMATION_SCHEMA.TABLES
                 WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?',
                [$table],
            ],
            'column' => [
                'SELECT COUNT(*) AS c FROM INFORMATION_SCHEMA.COLUMNS
                 WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?',
                [$table, $name],
            ],
            'index' => [
                'SELECT COUNT(*) AS c FROM INFORMATION_SCHEMA.STATISTICS
                 WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND INDEX_NAME = ?',
                [$table, $name],
            ],
            'trigger' => [
                'SELECT COUNT(*) AS c FROM INFORMATION_SCHEMA.TRIGGERS
                 WHERE TRIGGER_SCHEMA = DATABASE() AND EVENT_OBJECT_TABLE = ?
                   AND TRIGGER_NAME = ?',
                [$table, $name],
            ],
            'constraint' => [
                'SELECT COUNT(*) AS c FROM INFORMATION_SCHEMA.TABLE_CONSTRAINTS
                 WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND CONSTRAINT_NAME = ?',
                [$table, $name],
            ],
        ];
        if ($type === 'table_collation') {
            $row = Database::fetchOne(
                'SELECT TABLE_COLLATION AS c FROM INFORMATION_SCHEMA.TABLES
                 WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?',
                [$table]
            );
            return $row !== null && (string) $row['c'] === $name;
        }
        if ($type === 'trigger_contains') {
            $row = Database::fetchOne(
                'SELECT ACTION_STATEMENT AS t FROM INFORMATION_SCHEMA.TRIGGERS
                 WHERE TRIGGER_SCHEMA = DATABASE() AND EVENT_OBJECT_TABLE = ?
                   AND TRIGGER_NAME = ?',
                [$table, $name]
            );
            return $row !== null && str_contains((string) $row['t'], (string) ($marker[3] ?? ''));
        }
        if ($type === 'column_contains') {
            $row = Database::fetchOne(
                'SELECT COLUMN_TYPE AS t FROM INFORMATION_SCHEMA.COLUMNS
                 WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?',
                [$table, $name]
            );
            return $row !== null && str_contains((string) $row['t'], (string) ($marker[3] ?? ''));
        }
        if (!isset($queries[$type])) {
            return false;
        }
        [$sql, $params] = $queries[$type];
        $row = Database::fetchOne($sql, $params);
        return (int) ($row['c'] ?? 0) > 0;
    }

    /**
     * Bestaande DB zonder enige tracking (oude docker_init): markeer
     * migraties waarvan het resultaat aantoonbaar in het schema zit.
     * Zonder users-tabel is het een lege DB en wordt niets gemarkeerd.
     */
    private function bootstrapExistingDatabase(): void
    {
        if (!$this->tableExists('users')) {
            return;
        }
        $already = $this->getApplied();
        foreach ($this->getMigrationFiles() as $file) {
            $filename = basename($file);
            if (in_array($filename, $already, true)) {
                continue;
            }
            $marker = self::MARKERS[$filename] ?? null;
            if ($marker !== null && $this->markerPresent($marker)) {
                $this->markApplied($filename);
            }
        }
        $this->logger->info('Bestaande DB gebootstrapt via schema-markers', [
            'applied' => count($this->getApplied()),
        ]);
    }

    private function prepare(): void
    {
        $this->ensureTable();
        $this->bootstrapExistingDatabase();
    }

    /**
     * Run all pending migrations.
     *
     * @return array{applied: string[], skipped: string[], errors: array<int, array{file: string, error: string}>}
     */
    public function runPending(): array
    {
        $this->prepare();
        $applied = $this->getApplied();
        $results = ['applied' => [], 'skipped' => [], 'errors' => []];

        foreach ($this->getMigrationFiles() as $file) {
            $filename = basename($file);
            if (in_array($filename, $applied, true)) {
                $results['skipped'][] = $filename;
                continue;
            }

            $startTime = microtime(true);
            try {
                $sql = (string) file_get_contents($file);
                $statements = self::splitStatements($sql);

                // DDL doet in MariaDB een impliciete commit; transactie is
                // best-effort voor de DML-delen en de tracking-insert.
                Database::beginTransaction();
                foreach ($statements as $stmt) {
                    Database::execute($stmt);
                }
                $elapsedMs = (int) round((microtime(true) - $startTime) * 1000);
                Database::execute(
                    'INSERT INTO schema_migrations (filename, checksum, execution_time_ms) VALUES (?, ?, ?)',
                    [$filename, hash('sha256', $sql), $elapsedMs]
                );
                if (Database::inTransaction()) {
                    Database::commit();
                }
                $results['applied'][] = $filename;
                $this->logger->info('Migration applied', ['file' => $filename, 'time_ms' => $elapsedMs]);
            } catch (\Throwable $e) {
                Database::rollback();
                $results['errors'][] = ['file' => $filename, 'error' => $e->getMessage()];
                $this->logger->error('Migration failed', ['file' => $filename, 'error' => $e->getMessage()]);
                break; // Stop on first error — don't skip ahead
            }
        }

        if ($results['applied'] !== [] && class_exists(\GaragePro\Services\StatusCache::class)) {
            (new \GaragePro\Services\StatusCache())->invalidate();
        }
        return $results;
    }

    /**
     * Get migration status.
     *
     * @return array{pending: string[], applied: array<int, array<string, mixed>>}
     */
    public function status(): array
    {
        $this->prepare();
        $applied = Database::fetchAll(
            'SELECT filename, applied_at, execution_time_ms FROM schema_migrations ORDER BY id'
        );
        $appliedNames = array_column($applied, 'filename');
        $pending = [];
        foreach ($this->getMigrationFiles() as $file) {
            $name = basename($file);
            if (!in_array($name, $appliedNames, true)) {
                $pending[] = $name;
            }
        }
        return ['applied' => $applied, 'pending' => $pending];
    }

    /** Mark a migration as applied without running it (bootstrap). */
    public function markApplied(string $filename): void
    {
        $this->ensureTable();
        $file = $this->migrationsDir . '/' . $filename;
        $checksum = file_exists($file) ? (string) hash_file('sha256', $file) : 'manual';
        Database::execute(
            'INSERT IGNORE INTO schema_migrations (filename, checksum, execution_time_ms) VALUES (?, ?, 0)',
            [$filename, $checksum]
        );
    }

    /**
     * Split SQL into individual statements.
     *
     * @return string[]
     */
    /**
     * Split SQL in statements, DELIMITER-bewust zodat triggers
     * (BEGIN ... END$$) als één statement naar de DB gaan.
     *
     * @return string[]
     */
    public static function splitStatements(string $sql): array
    {
        $sql = (string) preg_replace('/--[^\n]*/', '', $sql);
        $sql = (string) preg_replace('/\/\*.*?\*\//s', '', $sql);
        $delimiter = ';';
        $statements = [];
        $buffer = '';
        foreach (explode("\n", $sql) as $line) {
            if (preg_match('/^\s*DELIMITER\s+(\S+)\s*$/i', $line, $m) === 1) {
                $delimiter = $m[1];
                continue;
            }
            $buffer .= $line . "\n";
            while (($pos = strpos($buffer, $delimiter)) !== false) {
                $stmt = trim(substr($buffer, 0, $pos));
                if ($stmt !== '') {
                    $statements[] = $stmt;
                }
                $buffer = substr($buffer, $pos + strlen($delimiter));
            }
        }
        $rest = trim($buffer);
        if ($rest !== '') {
            $statements[] = $rest;
        }
        return $statements;
    }
}
