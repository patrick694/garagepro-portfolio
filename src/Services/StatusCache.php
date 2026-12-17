<?php

declare(strict_types=1);

namespace GaragePro\Services;

use GaragePro\Core\Database;

/**
 * StatusCache — APCu-gebaseerde cache voor de status_definitions tabel.
 *
 * Alle status-data wordt 5 minuten gecachet zodat de DB niet bij elke
 * API-aanroep bevraagd hoeft te worden.
 *
 * Fallback: als APCu niet beschikbaar is (bijv. CLI-context) wordt een
 * request-scoped statische array als mini-cache gebruikt.
 *
 * Gebruik:
 *   $cache  = new StatusCache();
 *   $all    = $cache->getAll();             // Alle actieve statussen
 *   $status = $cache->getByCode('intake');  // Één status of null
 *   $next   = $cache->getTransitions('intake'); // Toegestane volgende statussen
 *   $cache->invalidate();                   // Gooit de cache weg
 */
class StatusCache
{
    private const CACHE_KEY = 'garagepro_status_definitions';
    private const CACHE_TTL = 300; // 5 minuten

    /** Request-scoped fallback (geen APCu). */
    private static ?array $memCache = null;

    // ── Public API ──────────────────────────────────────────────────────────

    /**
     * Geeft alle actieve status-definities terug (gecachet).
     *
     * @return array<int, array<string, mixed>>
     */
    public function getAll(): array
    {
        $data = $this->load();
        return array_values(array_filter($data, fn($s) => (bool)($s['is_active'] ?? true)));
    }

    /**
     * Geeft één status op basis van status_code, of null als niet gevonden.
     *
     * @return array<string, mixed>|null
     */
    public function getByCode(string $code): ?array
    {
        return $this->load()[$code] ?? null;
    }

    /**
     * Geeft een array van toegestane volgende status-codes voor $fromCode.
     *
     * @return string[]
     */
    public function getTransitions(string $fromCode): array
    {
        $status = $this->getByCode($fromCode);
        if ($status === null) {
            return [];
        }
        $raw = $status['can_transition_to'] ?? [];
        if (is_string($raw)) {
            $raw = json_decode($raw, true) ?? [];
        }
        return (array)$raw;
    }

    /**
     * Verwijdert de cache. Aanroepen na schrijfacties op status_definitions.
     */
    public function invalidate(): void
    {
        self::$memCache = null;
        if ($this->apcuAvailable()) {
            apcu_delete(self::CACHE_KEY);
        }
    }

    // ── Intern ──────────────────────────────────────────────────────────────

    /**
     * Laadt alle status-definities; leest uit cache of DB.
     *
     * @return array<string, array<string, mixed>>  geïndexeerd op status_code
     */
    private function load(): array
    {
        // 1. APCu cache
        if ($this->apcuAvailable()) {
            $success = false;
            $cached  = apcu_fetch(self::CACHE_KEY, $success);
            if ($success && is_array($cached)) {
                return $cached;
            }
        }

        // 2. Request-scoped fallback
        if (self::$memCache !== null) {
            return self::$memCache;
        }

        // 3. Lees uit DB en sla op
        $data = $this->fetchFromDb();
        self::$memCache = $data;

        if ($this->apcuAvailable()) {
            apcu_store(self::CACHE_KEY, $data, self::CACHE_TTL);
        }

        return $data;
    }

    /**
     * Leest de complete status_definitions tabel uit de DB.
     *
     * @return array<string, array<string, mixed>>
     */
    private function fetchFromDb(): array
    {
        $rows = Database::fetchAll(
            'SELECT status_code, display_name, can_transition_to,
                    requires_approval, sort_order, is_active
               FROM status_definitions
              ORDER BY sort_order ASC'
        );

        $indexed = [];
        foreach ($rows as $row) {
            $row['requires_approval'] = (bool)$row['requires_approval'];
            $raw = $row['can_transition_to'] ?? '[]';
            if (is_string($raw)) {
                $row['can_transition_to'] = json_decode($raw, true) ?? [];
            }
            $indexed[$row['status_code']] = $row;
        }

        return $indexed;
    }

    private function apcuAvailable(): bool
    {
        return \function_exists('apcu_fetch') && \ini_get('apc.enabled');
    }
}
