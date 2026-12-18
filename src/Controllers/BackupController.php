<?php

declare(strict_types=1);

namespace GaragePro\Controllers;

use GaragePro\Core\Controller;
use GaragePro\Core\Database;
use GaragePro\Core\Response;

/**
 * BackupController — Full database backup/restore via API
 */
class BackupController extends Controller
{
    /**
     * All tables to include in a full backup.
     */
    private array $tables = [
        'customers', 'vehicles', 'workorders', 'workorder_lines',
        'invoices', 'invoice_lines', 'suppliers', 'supplier_contacts', 'supplier_credentials',
        'orders', 'order_items', 'order_status_history',
        'stock_items', 'stock_movements',
        'employees', 'planning_items', 'time_entries',
        'replacement_vehicles', 'contracts', 'car_hotel_spots',
        'garage_register', 'garage_register_audit',
        'cashbook_entries', 'fleet_vehicles',
        'notifications_log',
    ];

    /**
     * GET /api/v1/backup — Full JSON dump of all tables
     */
    public function export(): Response
    {
        try {
            $user = $this->requireRole('admin');

            $backup = [
                'version' => '3.0',
                'created_at' => date('Y-m-d H:i:s'),
                'created_by' => $user['name'] ?? $user['email'] ?? 'system',
                'tables' => [],
            ];

            foreach ($this->tables as $table) {
                try {
                    $rows = Database::fetchAll("SELECT * FROM {$table}");
                    if ($table === 'supplier_credentials') {
                        foreach ($rows as &$row) {
                            foreach (['api_key', 'password', 'auth_token'] as $field) {
                                if (!empty($row[$field])) {
                                    $row[$field] = '[masked]';
                                }
                            }
                        }
                        unset($row);
                    }
                    $backup['tables'][$table] = $rows;
                } catch (\Exception $e) {
                    // Table might not exist yet
                    $backup['tables'][$table] = [];
                }
            }

            // Log the backup
            try {
                Database::execute(
                    "INSERT INTO backup_log (type, tables_included, created_by) VALUES (?, ?, ?)",
                    ['full', implode(',', $this->tables), $backup['created_by']]
                );
            } catch (\Exception $e) {
                // backup_log table might not exist
            }

            return $this->success($backup);
        } catch (\Throwable $e) {
            return $this->handleInternalError('Backup export error', $e);
        }
    }

    /**
     * POST /api/v1/restore — Restore from JSON backup
     *
     * Body: { "tables": { "customers": [...], "vehicles": [...], ... }, "mode": "replace"|"merge" }
     * - replace: truncate table first, then insert all
     * - merge: skip existing IDs, insert new ones
     */
    public function restore(): Response
    {
        try {
            $user = $this->requireRole('admin');
            $data = $this->getRequest()->getJson();

            if (empty($data['tables']) || !is_array($data['tables'])) {
                return $this->error('Geen data om te herstellen', 'VALIDATION_ERROR', [], 422);
            }

            $mode = $data['mode'] ?? 'replace';
            if (!in_array($mode, ['replace', 'merge'], true)) {
                return $this->error('mode moet replace of merge zijn', 'VALIDATION_ERROR', [], 422);
            }
            foreach ($data['tables'] as $rowsCheck) {
                if (!is_array($rowsCheck)) {
                    return $this->error('tables moet rijen-arrays bevatten', 'VALIDATION_ERROR', [], 422);
                }
                foreach ($rowsCheck as $rowCheck) {
                    if (!is_array($rowCheck)) {
                        return $this->error('Elke rij moet een object zijn', 'VALIDATION_ERROR', [], 422);
                    }
                    foreach ($rowCheck as $valueCheck) {
                        if (is_array($valueCheck) || is_object($valueCheck)) {
                            return $this->error(
                                'Rijwaarden moeten scalair zijn',
                                'VALIDATION_ERROR',
                                [],
                                422
                            );
                        }
                    }
                }
            }
            $results = [];

            Database::beginTransaction();

            // Disable FK checks during restore
            Database::execute("SET FOREIGN_KEY_CHECKS = 0");

            foreach ($data['tables'] as $table => $rows) {
                if (!in_array($table, $this->tables)) {
                    $results[$table] = ['status' => 'skipped', 'reason' => 'unknown table'];
                    continue;
                }

                try {
                    if ($mode === 'replace') {
                        Database::execute("DELETE FROM {$table}");
                    }

                    $inserted = 0;
                    foreach ($rows as $row) {
                        if (empty($row)) {
                            continue;
                        }

                        // Sanitize column names to prevent SQL injection
                        $sanitizedColumns = [];
                        foreach (array_keys($row) as $col) {
                            if (!preg_match('/^[a-zA-Z_][a-zA-Z0-9_]*$/', $col)) {
                                continue 2; // skip rows with invalid column names
                            }
                            $sanitizedColumns[] = "`{$col}`";
                        }

                        $columns = implode(', ', $sanitizedColumns);
                        $placeholders = implode(', ', array_fill(0, count($row), '?'));

                        if ($mode === 'merge') {
                            $sql = "INSERT IGNORE INTO {$table} ({$columns}) VALUES ({$placeholders})";
                        } else {
                            $sql = "INSERT INTO {$table} ({$columns}) VALUES ({$placeholders})";
                        }

                        Database::execute($sql, array_values($row));
                        $inserted++;
                    }

                    $results[$table] = ['status' => 'ok', 'rows' => $inserted];
                } catch (\Exception $e) {
                    $this->logger->error('Restore table error', ['table' => $table, 'error' => $e->getMessage()]);
                    $results[$table] = ['status' => 'error', 'message' => 'Import mislukt'];
                }
            }

            Database::execute("SET FOREIGN_KEY_CHECKS = 1");
            Database::commit();

            return $this->success([
                'message' => 'Restore voltooid',
                'mode' => $mode,
                'results' => $results,
            ]);
        } catch (\Throwable $e) {
            try {
                Database::rollback();
            } catch (\Throwable) {
                // rollback mag de oorspronkelijke fout (bv. 403) niet maskeren
            }
            return $this->handleInternalError('Restore error', $e);
        }
    }

    /**
     * GET /api/v1/backup/history — Backup history
     */
    public function history(): Response
    {
        try {
            $this->requirePermission('backup', 'history');
            $history = Database::fetchAll("SELECT * FROM backup_log ORDER BY created_at DESC LIMIT 50");
            return $this->success($history);
        } catch (\GaragePro\Exceptions\AuthorizationException $e) {
            throw $e;
        } catch (\GaragePro\Exceptions\AuthenticationException $e) {
            throw $e;
        } catch (\Exception $e) {
            // Alleen ontbrekende backup_log-tabel maskeren, geen auth-fouten
            return $this->success([]);
        }
    }
}
