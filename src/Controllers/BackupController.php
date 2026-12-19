<?php

declare(strict_types=1);

namespace GaragePro\Controllers;

use GaragePro\Core\Controller;
use GaragePro\Core\Database;
use GaragePro\Core\Response;
use GaragePro\Utils\RateLimiter;

/**
 * BackupController — Full database backup/restore via API
 *
 * De backup bevat alle bedrijfs- en instellingstabellen. Bewust
 * uitgesloten (credentials/sessies/techniek, nooit in een JSON-export):
 * users, customer_portal_accounts, customer_portal_log,
 * google_calendar_tokens, refresh_tokens, token_blacklist, rate_limits,
 * jobs, failed_jobs, schema_migrations en backup_log. Geheime velden in
 * meegeëxporteerde tabellen worden gemaskeerd (zie MASKED_FIELDS) en bij
 * restore nooit als letterlijke '[masked]' teruggezet: de bestaande
 * waarde in de database blijft dan behouden.
 *
 * Export en restore zijn step-up acties: naast een admin-token is
 * het huidige wachtwoord verplicht (current_password), zodat een
 * gestolen access-token alleen geen volledige data-export of
 * destructieve restore geeft. De export draagt een SHA-256
 * checksum over tabellen + uploads-manifest; restore verifieert
 * die (als aanwezig) vóór er iets wijzigt. De checksum is
 * integriteit tegen corruptie/geknoei onderweg, geen handtekening:
 * wie het bestand kan wijzigen kan ook de checksum herberekenen.
 * Bewaar backups daarom versleuteld en offsite (operator-taak,
 * zie docs/SECURITY.md).
 */
class BackupController extends Controller
{
    /** @var string[] Alle tabellen in een volledige backup. */
    private const TABLES = [
        'customers', 'vehicles', 'workorders', 'workorder_lines',
        'workorder_status_history', 'workorder_revisions', 'customer_approvals',
        'invoices', 'invoice_lines', 'invoice_emails',
        'suppliers', 'supplier_contacts', 'supplier_credentials',
        'orders', 'order_items', 'order_status_history',
        'stock_items', 'stock_movements',
        'employees', 'planning_items', 'time_entries',
        'replacement_vehicles', 'contracts', 'car_hotel_spots',
        'garage_register', 'garage_register_audit',
        'cashbook_entries', 'fleet_vehicles',
        'notifications', 'notifications_log',
        'coda_files', 'coda_statements', 'coda_transactions', 'coda_settings',
        'carpass_activities', 'carpass_observations', 'carpass_settings',
        'company_settings', 'status_definitions',
        'peppol_settings', 'peppol_log', 'incoming_invoices',
        'sepay_settings', 'sepay_transactions',
        'div_settings',
        'quote_portal_emails', 'quote_signatures',
        'workorder_inspections', 'security_audit_log',
        'invoice_payment_links', 'online_bookings',
    ];

    /**
     * Bewust uitgesloten tabellen (credentials/sessies/techniek).
     * Samen met TABLES dekt dit elke tabel in docker_init.sql;
     * de inventaris-test faalt zodra er een tabel bijkomt die
     * nergens is ingedeeld.
     *
     * @var string[]
     */
    private const EXCLUDED_TABLES = [
        'users', 'customer_portal_accounts', 'customer_portal_log',
        'google_calendar_tokens', 'refresh_tokens', 'token_blacklist',
        'rate_limits', 'jobs', 'failed_jobs', 'schema_migrations',
        'backup_log', 'user_two_factor', 'two_factor_recovery_codes',
        'two_factor_challenges', 'peppol_smp_cache', 'google_oauth_states',
    ];

    /** @var array<string, string[]> Geheime velden per tabel: maskeren bij export. */
    private const MASKED_FIELDS = [
        'supplier_credentials' => ['api_key', 'password', 'auth_token'],
        'peppol_settings' => ['api_key'],
        'sepay_settings' => ['private_key'],
        'div_settings' => ['webdiv_password'],
        'carpass_settings' => ['password'],
    ];

    private const MASK = '[masked]';

    /** @return string[] */
    public static function tables(): array
    {
        return self::TABLES;
    }

    /** @return string[] */
    public static function excludedTables(): array
    {
        return self::EXCLUDED_TABLES;
    }

    /**
     * Manifest van upload-bestanden (inspectiefoto's, factuur-
     * uploads): pad + grootte + sha256. De bestanden zelf zitten
     * bewust niet base64 in de JSON-backup (te groot); back-up de
     * uploads-map apart en verifieer met dit manifest.
     *
     * @return array<int, array{path: string, size: int, sha256: string}>
     */
    public static function uploadsManifest(?string $baseDir = null): array
    {
        $base = $baseDir ?? dirname(__DIR__, 2) . '/uploads';
        $manifest = [];
        foreach (['inspections', 'invoices'] as $sub) {
            $dir = $base . '/' . $sub;
            if (!is_dir($dir)) {
                continue;
            }
            foreach (scandir($dir) ?: [] as $file) {
                $path = $dir . '/' . $file;
                if (!is_file($path)) {
                    continue;
                }
                $manifest[] = [
                    'path' => 'uploads/' . $sub . '/' . $file,
                    'size' => (int) filesize($path),
                    'sha256' => (string) hash_file('sha256', $path),
                ];
            }
        }
        return $manifest;
    }

    /** @return array<string, string[]> */
    public static function maskedFields(): array
    {
        return self::MASKED_FIELDS;
    }

    /**
     * SHA-256 over de canonieke JSON van tabellen + manifest.
     * Associatieve arrays worden op sleutel gesorteerd zodat een
     * client die sleutels herordent dezelfde checksum krijgt;
     * rij-volgorde blijft betekenisvol.
     *
     * @param array<string, mixed> $tables
     * @param array<int, mixed> $uploadsManifest
     */
    public static function checksum(array $tables, array $uploadsManifest): string
    {
        $payload = self::canonicalize([
            'tables' => $tables,
            'uploads_manifest' => $uploadsManifest,
        ]);
        $json = json_encode(
            $payload,
            JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE
        );
        return 'sha256:' . hash('sha256', (string) $json);
    }

    private static function canonicalize(mixed $value): mixed
    {
        if (!is_array($value)) {
            return $value;
        }
        if (!array_is_list($value)) {
            ksort($value);
        }
        return array_map(
            fn (mixed $item): mixed => self::canonicalize($item),
            $value
        );
    }

    /**
     * Maskeer geheime velden in één exportrij. coda_settings is key/value:
     * waarden waarvan de sleutel naar een geheim verwijst worden gemaskeerd.
     *
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    public static function maskRow(string $table, array $row): array
    {
        foreach (self::MASKED_FIELDS[$table] ?? [] as $field) {
            if (!empty($row[$field])) {
                $row[$field] = self::MASK;
            }
        }
        if ($table === 'coda_settings' && !empty($row['setting_value'])) {
            $key = (string) ($row['setting_key'] ?? '');
            if (preg_match('/pass|secret|token|api[_-]?key/i', $key) === 1) {
                $row['setting_value'] = self::MASK;
            }
        }
        return $row;
    }

    /**
     * Maak één restore-rij veilig: alleen bestaande kolommen, en gemaskeerde
     * waarden worden vervangen door de huidige databasewaarde (of weggelaten
     * als die er niet is) zodat een restore nooit '[masked]' als credential
     * opslaat en bestaande secrets niet wist.
     *
     * @param array<string, mixed> $row
     * @param string[] $knownColumns
     * @param array<string, mixed>|null $existingRow
     * @return array<string, mixed>
     */
    public static function sanitizeRestoreRow(array $row, array $knownColumns, ?array $existingRow = null): array
    {
        $clean = [];
        foreach ($row as $col => $value) {
            if (!in_array($col, $knownColumns, true)) {
                continue;
            }
            if ($value === self::MASK) {
                if ($existingRow !== null && array_key_exists($col, $existingRow)) {
                    $clean[$col] = $existingRow[$col];
                }
                continue;
            }
            $clean[$col] = $value;
        }
        return $clean;
    }

    /**
     * POST /api/v1/backup {current_password} — Full JSON dump.
     * POST (geen GET) omdat step-up re-auth een body nodig heeft
     * en een export geen cacheerbare GET mag zijn.
     */
    public function export(): Response
    {
        try {
            $user = $this->requireRole('admin');
            [$allowed, , $retryAfter] = RateLimiter::check(
                'backup-export:' . (int) $user['user_id'],
                10,
                300,
                failClosed: true
            );
            if (!$allowed) {
                return $this->rateLimited($retryAfter);
            }
            $data = $this->getRequest()->getJson();
            if ($unknownError = $this->unknownFieldsError($data, ['current_password'])) {
                return $unknownError;
            }
            if (
                !$this->verifyCurrentPassword(
                    (int) $user['user_id'],
                    $data['current_password'] ?? null
                )
            ) {
                return $this->reauthRequired();
            }

            $backup = [
                'version' => '3.1',
                'created_at' => date('Y-m-d H:i:s'),
                'created_by' => $user['name'] ?? $user['email'] ?? 'system',
                'tables_included' => self::TABLES,
                'note' => 'Gebruikers, sessies/tokens en portal-accounts zijn bewust '
                    . 'uitgesloten; geheime velden zijn gemaskeerd. '
                    . 'Upload-bestanden staan niet in deze JSON: zie '
                    . 'uploads_manifest en back-up de uploads-map apart.',
                'uploads_manifest' => self::uploadsManifest(),
                'tables' => [],
            ];

            foreach (self::TABLES as $table) {
                try {
                    $rows = Database::fetchAll("SELECT * FROM {$table}");
                    $backup['tables'][$table] = array_map(
                        fn (array $row): array => self::maskRow($table, $row),
                        $rows
                    );
                } catch (\Exception $e) {
                    // Table might not exist yet
                    $backup['tables'][$table] = [];
                }
            }

            $backup['row_counts'] = array_map(
                fn (array $rows): int => count($rows),
                $backup['tables']
            );
            $backup['checksum'] = self::checksum(
                $backup['tables'],
                $backup['uploads_manifest']
            );

            // Log the backup
            try {
                Database::execute(
                    "INSERT INTO backup_log (type, tables_included, created_by) VALUES (?, ?, ?)",
                    ['full', implode(',', self::TABLES), $backup['created_by']]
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
     *
     * Atomisch: faalt één tabel, dan rolt de volledige restore terug en
     * blijft de database ongewijzigd (geen halve restore meer).
     */
    public function restore(): Response
    {
        try {
            $user = $this->requireRole('admin');
            [$allowed, , $retryAfter] = RateLimiter::check(
                'backup-restore:' . (int) $user['user_id'],
                5,
                300,
                failClosed: true
            );
            if (!$allowed) {
                return $this->rateLimited($retryAfter);
            }
            $data = $this->getRequest()->getJson();
            // Strikte top-level velden. De export-metadata blijft toegestaan
            // zodat een gedownloade backup ongewijzigd teruggestuurd kan
            // worden (export -> restore roundtrip). Rij-kolommen worden
            // apart gesaneerd (sanitizeRestoreRow) zodat een backup van een
            // oudere/nieuwere schema-versie blijft werken.
            if (
                $unknownError = $this->unknownFieldsError($data, [
                    'tables', 'mode', 'current_password',
                    'version', 'created_at', 'created_by', 'tables_included', 'note',
                    'uploads_manifest', 'row_counts', 'checksum',
                ])
            ) {
                return $unknownError;
            }

            if (empty($data['tables']) || !is_array($data['tables'])) {
                return $this->error('Geen data om te herstellen', 'VALIDATION_ERROR', [], 422);
            }

            if (
                !$this->verifyCurrentPassword(
                    (int) $user['user_id'],
                    $data['current_password'] ?? null
                )
            ) {
                return $this->reauthRequired();
            }

            // Integriteit: nieuwe exports dragen een checksum;
            // verifieer vóór de transactie. Oude backups zonder
            // checksum blijven restoreerbaar (step-up blijft
            // verplicht) maar bieden geen corruptie-detectie.
            if (isset($data['checksum'])) {
                $manifest = is_array($data['uploads_manifest'] ?? null)
                    ? $data['uploads_manifest'] : [];
                $expected = self::checksum($data['tables'], $manifest);
                if (
                    !is_string($data['checksum'])
                    || !hash_equals($expected, $data['checksum'])
                ) {
                    return $this->error(
                        'Checksum klopt niet — backup is corrupt of gewijzigd',
                        'CHECKSUM_MISMATCH',
                        [],
                        422
                    );
                }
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
            $hasError = false;

            Database::beginTransaction();
            try {
                // Disable FK checks during restore
                Database::execute("SET FOREIGN_KEY_CHECKS = 0");
                // Kasboek-delete-trigger (v47) staat DELETE alleen
                // toe met deze sessievlag; alleen hier gezet, na
                // step-up, en hieronder altijd gereset.
                Database::execute("SET @gp_restore = 1");

                foreach ($data['tables'] as $table => $rows) {
                    if (!in_array($table, self::TABLES, true)) {
                        $results[$table] = ['status' => 'skipped', 'reason' => 'unknown table'];
                        continue;
                    }

                    try {
                        $knownColumns = $this->tableColumns($table);
                        if ($knownColumns === []) {
                            throw new \RuntimeException("Tabel {$table} bestaat niet");
                        }

                        // Bestaande rijen bewaren om gemaskeerde secrets te behouden
                        // (alleen nodig voor tabellen met gemaskeerde velden).
                        $existingById = [];
                        $hasMasked = isset(self::MASKED_FIELDS[$table]) || $table === 'coda_settings';
                        if ($hasMasked && in_array('id', $knownColumns, true)) {
                            foreach (Database::fetchAll("SELECT * FROM {$table}") as $existing) {
                                $existingById[(string) $existing['id']] = $existing;
                            }
                        }

                        if ($mode === 'replace') {
                            Database::execute("DELETE FROM {$table}");
                        }

                        $inserted = 0;
                        foreach ($rows as $row) {
                            if (empty($row)) {
                                continue;
                            }
                            $existing = isset($row['id'])
                                ? ($existingById[(string) $row['id']] ?? null)
                                : null;
                            $clean = self::sanitizeRestoreRow($row, $knownColumns, $existing);
                            if ($clean === []) {
                                continue;
                            }

                            $columns = implode(
                                ', ',
                                array_map(fn (string $col): string => "`{$col}`", array_keys($clean))
                            );
                            $placeholders = implode(', ', array_fill(0, count($clean), '?'));
                            $verb = $mode === 'merge' ? 'INSERT IGNORE' : 'INSERT';

                            Database::execute(
                                "{$verb} INTO {$table} ({$columns}) VALUES ({$placeholders})",
                                array_values($clean)
                            );
                            $inserted++;
                        }

                        $results[$table] = ['status' => 'ok', 'rows' => $inserted];
                    } catch (\Exception $e) {
                        $this->logger->error(
                            'Restore table error',
                            ['table' => $table, 'error' => $e->getMessage()]
                        );
                        $results[$table] = ['status' => 'error', 'message' => 'Import mislukt'];
                        $hasError = true;
                        break;
                    }
                }

                Database::execute("SET @gp_restore = 0");
                Database::execute("SET FOREIGN_KEY_CHECKS = 1");

                if ($hasError) {
                    Database::rollback();
                    return $this->error(
                        'Restore mislukt — geen wijzigingen doorgevoerd',
                        'RESTORE_FAILED',
                        $results,
                        422
                    );
                }

                Database::commit();
            } catch (\Throwable $e) {
                try {
                    Database::execute("SET @gp_restore = 0");
                    Database::execute("SET FOREIGN_KEY_CHECKS = 1");
                } catch (\Throwable) {
                    // FK-checks herstellen mag de oorspronkelijke fout niet maskeren
                }
                try {
                    Database::rollback();
                } catch (\Throwable) {
                    // idem
                }
                throw $e;
            }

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
     * @return string[] Invoegbare kolomnamen van een tabel (leeg als
     * ze niet bestaat). GENERATED-kolommen (bv. vehicles.vin_normalized,
     * invoice_lines.total) staan wel in de export (SELECT *) maar
     * MariaDB weigert er een waarde voor bij INSERT; de database
     * herberekent ze zelf. Zonder deze filter faalde elke
     * JSON-restore zodra er een voertuig in de backup zat
     * (gevonden in de wegwerp-restore-test, audit 2026-12-19).
     */
    private function tableColumns(string $table): array
    {
        $rows = Database::fetchAll(
            'SELECT COLUMN_NAME AS name FROM information_schema.COLUMNS '
            . 'WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? '
            . "AND EXTRA NOT LIKE '%GENERATED%'",
            [$table]
        );
        return array_map(fn (array $row): string => (string) $row['name'], $rows);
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
