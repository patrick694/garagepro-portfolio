<?php

declare(strict_types=1);

namespace GaragePro\Controllers;

use GaragePro\Core\Controller;
use GaragePro\Core\Database;
use GaragePro\Core\Response;
use GaragePro\Services\CompanySettings;

class SettingsController extends Controller
{
    private const ALLOWED = [
        'company_name','legal_name','legal_form',
        'address','postal_code','city',
        'phone','email','website',
        'vat_number','kbo_number','erkenning',
        'iban','bic',
        'invoice_footer','payment_note',
        'default_vat_rate','payment_days',
        'invoice_prefix','workorder_prefix','labor_rate',
        'logo_url',
        'booking_enabled','booking_open_time','booking_close_time',
        'booking_slot_minutes','booking_capacity_per_slot',
    ];

    private ?array $tableColumnsCache = null;

    private function getTableColumns(): array
    {
        if ($this->tableColumnsCache !== null) {
            return $this->tableColumnsCache;
        }

        $rows = Database::fetchAll("SHOW COLUMNS FROM company_settings");
        $this->tableColumnsCache = array_map(static fn(array $row): string => (string)($row['Field'] ?? ''), $rows);
        return $this->tableColumnsCache;
    }

    private function normalizeSettingsPayload(array $row): array
    {
        // Nooit kolommen buiten de allowlist teruggeven (ook niet als
        // de tabel extra/gevoelige kolommen krijgt)
        $row = array_intersect_key($row, array_flip(self::ALLOWED));

        $defaults = CompanySettings::defaults();

        $merged = array_merge($defaults, $row);

        foreach ($merged as $key => $value) {
            if (is_string($value)) {
                $merged[$key] = $this->sanitizeUtf8($value);
            }
        }

        return $merged;
    }

    private function sanitizeUtf8(string $value): string
    {
        if (preg_match('//u', $value) === 1) {
            return $value;
        }

        if (function_exists('iconv')) {
            $converted = @iconv('UTF-8', 'UTF-8//IGNORE', $value);
            if ($converted !== false) {
                return $converted;
            }
        }

        return utf8_encode($value);
    }

    public function get(): Response
    {
        try {
            $this->requirePermission('settings', 'index');
            $columns = array_values(array_intersect(self::ALLOWED, $this->getTableColumns()));
            if (empty($columns)) {
                return $this->error('company_settings tabel niet beschikbaar', 'SETTINGS_TABLE_MISSING', [], 500);
            }

            $sqlColumns = implode(', ', array_map(static fn(string $col): string => "`{$col}`", $columns));
            $row = Database::fetchOne("SELECT {$sqlColumns} FROM company_settings WHERE id = 1");
            // Lege tabel (verse/demo installatie zonder seed-rij) is geen
            // fout: geef de defaults terug zodat de UI kan opslaan.
            return $this->success($this->normalizeSettingsPayload($row ?? []));
        } catch (\Throwable $e) {
            return $this->handleInternalError('Settings get error', $e);
        }
    }
    public function update(): Response
    {
        try {
            $this->requireRole('admin');
            $body = $this->request->getJson();
            if ($unknownError = $this->unknownFieldsError($body, self::ALLOWED)) {
                return $unknownError;
            }
            if (empty($body)) {
                return $this->error('Lege payload', 'EMPTY_PAYLOAD', [], 422);
            }

            $existingColumns = $this->getTableColumns();
            $allowedColumns = array_values(array_intersect(self::ALLOWED, $existingColumns));

            $fields = [];
            $values = [];
            foreach ($allowedColumns as $col) {
                if (array_key_exists($col, $body)) {
                    if (!is_scalar($body[$col]) && $body[$col] !== null) {
                        return $this->error(
                            "Veld {$col} moet een scalar zijn",
                            'VALIDATION_ERROR',
                            [],
                            422
                        );
                    }
                    // Numerieke velden: "abc" werd via (float)-cast stil 0.
                    if (
                        in_array($col, ['default_vat_rate', 'payment_days', 'labor_rate', 'booking_slot_minutes', 'booking_capacity_per_slot', 'booking_enabled'], true)
                        && !is_numeric($body[$col])
                    ) {
                        return $this->error("{$col} moet een getal zijn", 'VALIDATION_ERROR', [], 422);
                    }
                    if ($col === 'default_vat_rate' && ((float) $body[$col] < 0 || (float) $body[$col] > 100)) {
                        return $this->error('default_vat_rate moet tussen 0 en 100 liggen', 'VALIDATION_ERROR', [], 422);
                    }
                    if ($col === 'payment_days' && ((int) $body[$col] < 0 || (int) $body[$col] > 365)) {
                        return $this->error('payment_days moet tussen 0 en 365 liggen', 'VALIDATION_ERROR', [], 422);
                    }
                    if ($col === 'booking_enabled' && !in_array((int) $body[$col], [0, 1], true)) {
                        return $this->error('booking_enabled moet 0 of 1 zijn', 'VALIDATION_ERROR', [], 422);
                    }
                    if ($col === 'booking_slot_minutes' && ((int) $body[$col] < 15 || (int) $body[$col] > 480)) {
                        return $this->error('booking_slot_minutes moet 15-480 zijn', 'VALIDATION_ERROR', [], 422);
                    }
                    if ($col === 'booking_capacity_per_slot' && ((int) $body[$col] < 1 || (int) $body[$col] > 50)) {
                        return $this->error('booking_capacity_per_slot moet 1-50 zijn', 'VALIDATION_ERROR', [], 422);
                    }
                    if (
                        in_array($col, ['booking_open_time', 'booking_close_time'], true)
                        && !preg_match('/^([01][0-9]|2[0-3]):[0-5][0-9](:[0-5][0-9])?$/', (string) $body[$col])
                    ) {
                        return $this->error("$col moet HH:MM zijn", 'VALIDATION_ERROR', [], 422);
                    }
                    if ($col === 'labor_rate' && (float) $body[$col] < 0) {
                        return $this->error('labor_rate mag niet negatief zijn', 'VALIDATION_ERROR', [], 422);
                    }
                    if (is_string($body[$col]) && mb_strlen($body[$col]) > 1000) {
                        return $this->error("{$col} is te lang (max 1000 tekens)", 'VALIDATION_ERROR', [], 422);
                    }
                    if (
                        $col === 'email' && $body[$col] !== '' && $body[$col] !== null
                        && !filter_var($body[$col], FILTER_VALIDATE_EMAIL)
                    ) {
                        return $this->error('Ongeldig emailadres', 'VALIDATION_ERROR', [], 422);
                    }
                    // Alleen http(s)-URL's: geen javascript:/data: in
                    // website/logo dat later in de UI als link/src landt.
                    if (
                        in_array($col, ['website', 'logo_url'], true)
                        && is_string($body[$col]) && $body[$col] !== ''
                        && !preg_match('#^https?://#i', $body[$col])
                    ) {
                        return $this->error("{$col} moet met http:// of https:// beginnen", 'VALIDATION_ERROR', [], 422);
                    }
                    $fields[] = "`{$col}` = ?";
                    $values[] = in_array($col, ['default_vat_rate', 'payment_days'], true)
                        ? (int) $body[$col]
                        : ($col === 'labor_rate' ? (float) $body[$col] : (string) ($body[$col] ?? ''));
                }
            }
            if (empty($fields)) {
                return $this->error('Geen geldige velden', 'NO_VALID_FIELDS', [], 422);
            }
            // Upsert: bestaat de singleton-rij nog niet, maak hem aan.
            $insertCols = array_map(
                static fn(string $field): string => trim(explode('=', $field)[0]),
                $fields
            );
            Database::execute(
                'INSERT INTO company_settings (id, ' . implode(', ', $insertCols) . ') VALUES (1, '
                . implode(', ', array_fill(0, count($values), '?')) . ') '
                . 'ON DUPLICATE KEY UPDATE ' . implode(', ', $fields),
                array_merge($values, $values)
            );
            $sqlColumns = implode(', ', array_map(static fn(string $col): string => "`{$col}`", $allowedColumns));
            $updated = Database::fetchOne("SELECT {$sqlColumns} FROM company_settings WHERE id = 1");
            return $this->getResponse()->json([
                'success' => true,
                'data' => $this->normalizeSettingsPayload($updated ?? []),
                'message' => 'Instellingen opgeslagen',
            ]);
        } catch (\Throwable $e) {
            return $this->handleInternalError('Settings update error', $e);
        }
    }
}
