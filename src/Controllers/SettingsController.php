<?php

declare(strict_types=1);

namespace GaragePro\Controllers;

use GaragePro\Core\Controller;
use GaragePro\Core\Database;
use GaragePro\Core\Response;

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
        'invoice_prefix','workorder_prefix',
        'logo_url',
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

        $defaults = [
            'company_name' => '',
            'legal_name' => '',
            'legal_form' => '',
            'address' => '',
            'postal_code' => '',
            'city' => '',
            'phone' => '',
            'email' => '',
            'website' => '',
            'vat_number' => '',
            'kbo_number' => '',
            'erkenning' => '',
            'iban' => '',
            'bic' => '',
            'invoice_footer' => '',
            'payment_note' => '',
            'default_vat_rate' => 21,
            'payment_days' => 30,
            'invoice_prefix' => 'FACT',
            'workorder_prefix' => 'WO',
            'logo_url' => '',
        ];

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
            if (!$row) {
                return $this->notFound('Geen instellingen');
            }

            return $this->success($this->normalizeSettingsPayload($row));
        } catch (\Throwable $e) {
            return $this->handleInternalError('Settings get error', $e);
        }
    }
    public function update(): Response
    {
        try {
            $this->requireRole('admin');
            $body = $this->request->getJson();
            if (empty($body)) {
                return $this->error('Lege payload', 'EMPTY_PAYLOAD', [], 400);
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
                    $fields[] = "`{$col}` = ?";
                    $values[] = in_array($col, ['default_vat_rate', 'payment_days'], true)
                        ? (int) $body[$col] : (string) ($body[$col] ?? '');
                }
            }
            if (empty($fields)) {
                return $this->error('Geen geldige velden', 'NO_VALID_FIELDS', [], 400);
            }
            Database::execute("UPDATE company_settings SET " . implode(', ', $fields) . " WHERE id = 1", $values);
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
