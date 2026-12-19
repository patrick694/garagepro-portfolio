<?php

declare(strict_types=1);

namespace GaragePro\Controllers;

use GaragePro\Core\Controller;
use GaragePro\Core\Database;
use GaragePro\Core\Response;
use GaragePro\Services\CompanySettings;

/**
 * Bedrijfsinstellingen (company_settings, singleton id=1).
 *
 * Contract voor de UI:
 *   GET /api/v1/settings (permissie settings/index)
 *     → 200 {success:true, data:{...alle ALLOWED-keys...}}
 *       Booking-keys zijn altijd aanwezig, ook zonder seed-rij:
 *       booking_enabled (int 0|1), booking_open_time /
 *       booking_close_time ("HH:MM"), booking_slot_minutes (int),
 *       booking_capacity_per_slot (int). Defaults: 1, 08:00, 17:00,
 *       60, 2.
 *   PUT /api/v1/settings (alleen admin), partiële payload met
 *     alleen ALLOWED-keys; onbekende keys → 422.
 *     booking_enabled accepteert 0|1, "0"|"1" en true|false;
 *     slot 15-480 min, capaciteit 1-50, tijden "HH:MM" (seconden
 *     worden afgekapt), openingstijd < sluitingstijd en het slot
 *     moet in het venster passen (ook t.o.v. opgeslagen waarden).
 *     Validatiefouten: 422 {success:false, error:{code:
 *     "VALIDATION_ERROR", message, details:{veld: NL-melding}}}
 *     met álle foute velden in details.
 *     Succes: 200 {success:true, data:{...volledige settings...},
 *     message:"Instellingen opgeslagen"}.
 */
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

    /** Gehele getallen: veld => [min, max, NL-label]. */
    private const INT_FIELDS = [
        'default_vat_rate' => [0, 100, 'Standaard BTW-tarief'],
        'payment_days' => [0, 365, 'Betaaltermijn (dagen)'],
        'booking_slot_minutes' => [15, 480, 'Slotduur (minuten)'],
        'booking_capacity_per_slot' => [1, 50, 'Capaciteit per slot'],
    ];

    /** Tekstvelden: veld => max lengte (kolomlimiet). */
    private const STRING_FIELDS = [
        'company_name' => 255,
        'legal_name' => 255,
        'legal_form' => 100,
        'address' => 255,
        'postal_code' => 20,
        'city' => 100,
        'phone' => 50,
        'email' => 255,
        'website' => 255,
        'vat_number' => 50,
        'kbo_number' => 50,
        'erkenning' => 100,
        'iban' => 50,
        'bic' => 20,
        'invoice_footer' => 1000,
        'payment_note' => 1000,
        'invoice_prefix' => 20,
        'workorder_prefix' => 20,
        'logo_url' => 500,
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

    /**
     * Rij (of lege array) → volledige payload met defaults en
     * vaste types, zodat de UI nooit ontbrekende keys of
     * string-getallen hoeft op te vangen.
     *
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    public static function normalizePayload(array $row): array
    {
        // Nooit kolommen buiten de allowlist teruggeven (ook niet als
        // de tabel extra/gevoelige kolommen krijgt); null = default.
        $row = array_filter(
            array_intersect_key($row, array_flip(self::ALLOWED)),
            static fn(mixed $value): bool => $value !== null
        );
        $merged = array_merge(CompanySettings::defaults(), $row);

        foreach (array_keys(self::INT_FIELDS) as $key) {
            $merged[$key] = (int) $merged[$key];
        }
        $merged['booking_enabled'] = (int) (bool) $merged['booking_enabled'];
        $merged['labor_rate'] = (float) $merged['labor_rate'];
        foreach (['booking_open_time', 'booking_close_time'] as $key) {
            $merged[$key] = substr((string) $merged[$key], 0, 5);
        }
        foreach ($merged as $key => $value) {
            if (is_string($value)) {
                $merged[$key] = self::sanitizeUtf8($value);
            }
        }

        return $merged;
    }

    private static function sanitizeUtf8(string $value): string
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
        // utf8_encode() is deprecated sinds PHP 8.2.
        return mb_convert_encoding($value, 'UTF-8', 'ISO-8859-1');
    }

    /**
     * Valideer een (partiële) settings-payload puur, zonder DB.
     * $current is de genormaliseerde huidige stand voor de
     * kruiscontroles (open < sluit, slot past in venster).
     *
     * @param array<string, mixed> $body
     * @param array<string, mixed> $current
     * @return array{errors: array<string, string>, values: array<string, mixed>}
     */
    public static function validatePayload(array $body, array $current): array
    {
        $errors = [];
        $values = [];

        foreach ($body as $col => $raw) {
            if (!in_array($col, self::ALLOWED, true)) {
                $errors[$col] = 'Onbekend veld';
                continue;
            }
            if (!is_scalar($raw) && $raw !== null) {
                $errors[$col] = 'Moet een eenvoudige waarde zijn';
                continue;
            }

            if ($col === 'booking_enabled') {
                $enabled = self::parseEnabled($raw);
                if ($enabled === null) {
                    $errors[$col] = 'Online boeken aan/uit moet 0 of 1 zijn';
                } else {
                    $values[$col] = $enabled;
                }
                continue;
            }

            if (isset(self::INT_FIELDS[$col])) {
                [$min, $max, $label] = self::INT_FIELDS[$col];
                $int = self::parseInt($raw);
                if ($int === null) {
                    $errors[$col] = $label . ' moet een geheel getal zijn';
                } elseif ($int < $min || $int > $max) {
                    $errors[$col] = $label . " moet tussen {$min} en {$max} liggen";
                } else {
                    $values[$col] = $int;
                }
                continue;
            }

            if ($col === 'labor_rate') {
                if (is_bool($raw) || !is_numeric($raw)) {
                    $errors[$col] = 'Uurtarief moet een getal zijn';
                } elseif ((float) $raw < 0 || (float) $raw > 999999.99) {
                    $errors[$col] = 'Uurtarief moet tussen 0 en 999999,99 liggen';
                } else {
                    $values[$col] = (float) $raw;
                }
                continue;
            }

            if ($col === 'booking_open_time' || $col === 'booking_close_time') {
                $label = $col === 'booking_open_time' ? 'Openingstijd' : 'Sluitingstijd';
                if (!is_string($raw) || !preg_match('/^([01][0-9]|2[0-3]):[0-5][0-9](:[0-5][0-9])?$/', $raw)) {
                    $errors[$col] = $label . ' moet een tijd in HH:MM-formaat zijn';
                } else {
                    $values[$col] = substr($raw, 0, 5);
                }
                continue;
            }

            // Tekstvelden; null betekent leegmaken.
            $value = $raw === null ? '' : (string) $raw;
            $max = self::STRING_FIELDS[$col] ?? 1000;
            if (mb_strlen($value) > $max) {
                $errors[$col] = "Is te lang (max {$max} tekens)";
                continue;
            }
            if ($col === 'email' && $value !== '' && !filter_var($value, FILTER_VALIDATE_EMAIL)) {
                $errors[$col] = 'Ongeldig e-mailadres';
                continue;
            }
            // Alleen http(s)-URL's: geen javascript:/data: in
            // website/logo dat later in de UI als link/src landt.
            if (
                in_array($col, ['website', 'logo_url'], true)
                && $value !== ''
                && !preg_match('#^https?://#i', $value)
            ) {
                $errors[$col] = 'Moet met http:// of https:// beginnen';
                continue;
            }
            $values[$col] = $value;
        }

        // Kruiscontroles op de effectieve stand (payload over
        // huidige waarden), alleen als de betrokken velden zelf
        // geldig waren.
        $effective = array_merge($current, $values);
        $open = (string) ($effective['booking_open_time'] ?? '08:00');
        $close = (string) ($effective['booking_close_time'] ?? '17:00');
        if (!isset($errors['booking_open_time']) && !isset($errors['booking_close_time'])) {
            if ($close <= $open) {
                $msg = 'Openingstijd moet vóór de sluitingstijd liggen';
                $errors['booking_open_time'] = $msg;
                $errors['booking_close_time'] = $msg;
            } elseif (!isset($errors['booking_slot_minutes'])) {
                $window = self::toMinutes($close) - self::toMinutes($open);
                if ((int) ($effective['booking_slot_minutes'] ?? 60) > $window) {
                    $errors['booking_slot_minutes'] =
                        'Slotduur past niet in het venster tussen opening en sluiting';
                }
            }
        }

        return ['errors' => $errors, 'values' => $values];
    }

    private static function parseEnabled(mixed $raw): ?int
    {
        if (is_bool($raw)) {
            return $raw ? 1 : 0;
        }
        $int = self::parseInt($raw);
        return ($int === 0 || $int === 1) ? $int : null;
    }

    /** Geheel getal uit int, integrale float of numerieke string. */
    private static function parseInt(mixed $raw): ?int
    {
        if (is_bool($raw) || $raw === null || !is_numeric($raw)) {
            return null;
        }
        $float = (float) $raw;
        if (floor($float) !== $float) {
            return null;
        }
        return (int) $float;
    }

    private static function toMinutes(string $time): int
    {
        [$hours, $minutes] = array_map('intval', explode(':', substr($time, 0, 5)));
        return $hours * 60 + $minutes;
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
            $payload = self::normalizePayload($row ?? []);
            if (
                \GaragePro\Config\DemoMode::enabled()
                || $this->currentRole() === 'receptie'
            ) {
                // Demo-login is publiek en receptie heeft de volledige
                // IBAN/BIC niet nodig: nooit volledig tonen.
                foreach (['iban', 'bic'] as $field) {
                    $value = (string) ($payload[$field] ?? '');
                    $payload[$field] = $value === ''
                        ? ''
                        : str_repeat('*', max(0, strlen($value) - 4)) . substr($value, -4);
                }
            }
            return $this->success($payload);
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
            $sqlColumns = implode(', ', array_map(static fn(string $col): string => "`{$col}`", $allowedColumns));
            $currentRow = Database::fetchOne("SELECT {$sqlColumns} FROM company_settings WHERE id = 1");
            $current = self::normalizePayload($currentRow ?? []);

            ['errors' => $errors, 'values' => $values] = self::validatePayload($body, $current);
            if ($errors !== []) {
                // Veldnaam ook in de message: de UI vertaalt de
                // melding per veld en zoekt de key in de tekst;
                // details blijft de machineleesbare map.
                $parts = [];
                foreach ($errors as $field => $msg) {
                    $parts[] = $field . ': ' . $msg;
                }
                return $this->error(
                    'Validatie mislukt: ' . implode('; ', $parts),
                    'VALIDATION_ERROR',
                    $errors,
                    422
                );
            }
            // Alleen kolommen schrijven die de tabel echt heeft
            // (oudere installatie zonder v41-kolommen).
            $values = array_intersect_key($values, array_flip($allowedColumns));
            if (empty($values)) {
                return $this->error('Geen geldige velden', 'NO_VALID_FIELDS', [], 422);
            }

            $fields = [];
            foreach (array_keys($values) as $col) {
                $fields[] = "`{$col}` = ?";
            }
            $params = array_values($values);
            // Upsert: bestaat de singleton-rij nog niet, maak hem aan.
            $insertCols = array_map(
                static fn(string $col): string => "`{$col}`",
                array_keys($values)
            );
            Database::execute(
                'INSERT INTO company_settings (id, ' . implode(', ', $insertCols) . ') VALUES (1, '
                . implode(', ', array_fill(0, count($params), '?')) . ') '
                . 'ON DUPLICATE KEY UPDATE ' . implode(', ', $fields),
                array_merge($params, $params)
            );
            $updated = Database::fetchOne("SELECT {$sqlColumns} FROM company_settings WHERE id = 1");
            return $this->getResponse()->json([
                'success' => true,
                'data' => self::normalizePayload($updated ?? []),
                'message' => 'Instellingen opgeslagen',
            ]);
        } catch (\Throwable $e) {
            return $this->handleInternalError('Settings update error', $e);
        }
    }
}
