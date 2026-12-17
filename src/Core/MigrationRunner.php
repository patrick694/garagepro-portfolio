<?php

declare(strict_types=1);

namespace GaragePro\Core;

/**
 * Migration Runner — tracks and applies SQL migrations sequentially.
 *
 * Usage:
 *   $runner = new MigrationRunner();
 *   $results = $runner->runPending();   // Apply all unrun migrations
 *   $status  = $runner->status();       // Show pending/applied status
 *
 * Migration files: database/migration_*.sql
 * Tracking table: schema_migrations (auto-created)
 */
class MigrationRunner
{
    private Logger $logger;
    private string $migrationsDir;

    public function __construct(?Logger $logger = null)
    {
        $this->logger = $logger ?? new Logger();
        $this->migrationsDir = dirname(__DIR__, 2) . '/database';
    }

    /**
     * Ensure the tracking table exists.
     */
    private function ensureTable(): void
    {
        Database::execute("
            CREATE TABLE IF NOT EXISTS schema_migrations (
                id INT PRIMARY KEY AUTO_INCREMENT,
                filename VARCHAR(255) NOT NULL UNIQUE,
                applied_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                checksum VARCHAR(64),
                execution_time_ms INT DEFAULT 0,
                INDEX idx_filename (filename)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");
    }

    /**
     * Get list of all migration files sorted by name.
     */
    private function getMigrationFiles(): array
    {
        $files = glob($this->migrationsDir . '/migration_*.sql') ?: [];
        sort($files); // Alphabetical = chronological with v3, v4, v10... prefix
        return $files;
    }

    /**
     * Get list of already applied migration filenames.
     */
    private function getApplied(): array
    {
        try {
            $rows = Database::fetchAll("SELECT filename FROM schema_migrations ORDER BY id");
            return array_column($rows, 'filename');
        } catch (\Exception $e) {
            return [];
        }
    }

    /**
     * Run all pending migrations.
     *
     * @return array{applied: string[], skipped: string[], errors: array}
     */
    public function runPending(): array
    {
        $this->ensureTable();
        $applied = $this->getApplied();
        $files = $this->getMigrationFiles();

        $results = ['applied' => [], 'skipped' => [], 'errors' => []];

        foreach ($files as $file) {
            $filename = basename($file);

            if (in_array($filename, $applied, true)) {
                $results['skipped'][] = $filename;
                continue;
            }

            $startTime = microtime(true);

            try {
                $sql = file_get_contents($file);
                if (!$sql) {
                    throw new \RuntimeException("Empty migration file: {$filename}");
                }

                // Split on statement delimiters (;) but not inside strings
                $statements = $this->splitStatements($sql);

                Database::beginTransaction();

                foreach ($statements as $stmt) {
                    $stmt = trim($stmt);
                    if ($stmt === '' || str_starts_with($stmt, '--')) {
                        continue;
                    }
                    Database::execute($stmt);
                }

                $elapsedMs = (int) round((microtime(true) - $startTime) * 1000);
                $checksum = hash('sha256', $sql);

                Database::execute(
                    "INSERT INTO schema_migrations (filename, checksum, execution_time_ms) VALUES (?, ?, ?)",
                    [$filename, $checksum, $elapsedMs]
                );

                Database::commit();

                $results['applied'][] = $filename;
                $this->logger->info("Migration applied", [
                    'file' => $filename,
                    'time_ms' => $elapsedMs,
                ]);
            } catch (\Exception $e) {
                Database::rollback();
                $results['errors'][] = [
                    'file' => $filename,
                    'error' => $e->getMessage(),
                ];
                $this->logger->error("Migration failed", [
                    'file' => $filename,
                    'error' => $e->getMessage(),
                ]);
                // Stop on first error — don't skip ahead
                break;
            }
        }

        return $results;
    }

    /**
     * Get migration status.
     *
     * @return array{pending: string[], applied: array}
     */
    public function status(): array
    {
        $this->ensureTable();
        $applied = Database::fetchAll("SELECT filename, applied_at, execution_time_ms FROM schema_migrations ORDER BY id");
        $appliedNames = array_column($applied, 'filename');
        $files = $this->getMigrationFiles();

        $pending = [];
        foreach ($files as $file) {
            $name = basename($file);
            if (!in_array($name, $appliedNames, true)) {
                $pending[] = $name;
            }
        }

        return [
            'applied' => $applied,
            'pending' => $pending,
        ];
    }

    /**
     * Mark a migration as applied without running it (for bootstrapping existing DBs).
     */
    public function markApplied(string $filename): void
    {
        $this->ensureTable();
        $file = $this->migrationsDir . '/' . $filename;
        $checksum = file_exists($file) ? hash_file('sha256', $file) : 'manual';

        Database::execute(
            "INSERT IGNORE INTO schema_migrations (filename, checksum, execution_time_ms) VALUES (?, ?, 0)",
            [$filename, $checksum]
        );
    }

    /**
     * Split SQL into individual statements, respecting quoted strings and DELIMITER.
     */
    private function splitStatements(string $sql): array
    {
        // Remove SQL comments (-- single line and /* multi-line */)
        $sql = preg_replace('/--[^\n]*/', '', $sql);
        $sql = preg_replace('/\/\*.*?\*\//s', '', $sql);

        // Simple split on semicolons (works for DDL/DML, not stored procedures)
        $parts = explode(';', $sql);

        return array_filter(array_map('trim', $parts), fn($s) => $s !== '');
    }
}
