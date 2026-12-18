<?php

declare(strict_types=1);

namespace GaragePro\Utils;

use GaragePro\Core\Database;

/**
 * RateLimiter — atomische database-backed rate limiting.
 *
 * Vervangt de file-based implementatie in SecurityHelper die een race condition
 * had (lezen + schrijven niet atomisch).
 *
 * Werkt via INSERT ON DUPLICATE KEY UPDATE: één SQL-statement dat zowel
 * het venster reset als de teller verhoogt — atomisch in InnoDB.
 *
 * Gebruik:
 *   [$allowed, $remaining, $retryAfter] = RateLimiter::check("login:{$ip}", 5, 300);
 *   if (!$allowed) {
 *       return $response->header('Retry-After', $retryAfter)->status(429);
 *   }
 */
class RateLimiter
{
    /**
     * Controleer rate limit en verhoog teller atomisch.
     *
     * @param  string $key         Unieke sleutel (bijv. "login:1.2.3.4")
     * @param  int    $maxRequests Maximum aantal verzoeken per venster
     * @param  int    $windowSecs  Tijdvenster in seconden
     *
     * @return array{0: bool, 1: int, 2: int}
     *         [toegestaan, resterend, retry-after-seconden]
     */
    public static function check(
        string $key,
        int $maxRequests = 60,
        int $windowSecs = 60,
        bool $failClosed = false
    ): array {
        try {
            $db = Database::getInstance();

            // Atomische upsert:
            // - Als record niet bestaat: aanmaken met count=1
            // - Als venster verlopen is: count resetten naar 1
            // - Anders: count ophogen
            $db->prepare(
                'INSERT INTO rate_limits (cache_key, requests, window_start)
                 VALUES (:key, 1, NOW())
                 ON DUPLICATE KEY UPDATE
                     requests = IF(
                         window_start < DATE_SUB(NOW(), INTERVAL :window SECOND),
                         1,
                         requests + 1
                     ),
                     window_start = IF(
                         window_start < DATE_SUB(NOW(), INTERVAL :window2 SECOND),
                         NOW(),
                         window_start
                     )'
            )->execute([':key' => $key, ':window' => $windowSecs, ':window2' => $windowSecs]);

            // Lees huidige stand terug
            $row = $db->prepare(
                'SELECT requests, window_start FROM rate_limits WHERE cache_key = :key'
            );
            $row->execute([':key' => $key]);
            $data = $row->fetch(\PDO::FETCH_ASSOC);

            $current   = (int) ($data['requests'] ?? 1);
            $remaining = max(0, $maxRequests - $current);
            $allowed   = $current <= $maxRequests;

            // Bereken hoelang nog wachten (voor Retry-After header)
            $retryAfter = 0;
            if (!$allowed && $data) {
                // window_start is DB-UTC (zie Database-conventie).
                $windowEnd  = (int) strtotime($data['window_start'] . ' UTC') + $windowSecs;
                $retryAfter = max(0, $windowEnd - time());
            }

            return [$allowed, $remaining, $retryAfter];
        } catch (\Throwable $e) {
            // Auth/portal/cron zijn fail-closed: zonder limiter is
            // brute-force onbegrensd, dus weiger liever (429) dan
            // open te vallen. Overige (publieke, niet-auth) checks
            // blijven fail-open zodat een DB-storing geen DoS wordt.
            error_log('[RateLimiter] DB-fout: ' . $e->getMessage());
            return $failClosed ? [false, 0, $windowSecs] : [true, $maxRequests, 0];
        }
    }

    /**
     * Reset de teller voor een bepaalde sleutel (bijv. na succesvolle login).
     */
    public static function reset(string $key): void
    {
        try {
            Database::getInstance()
                ->prepare('DELETE FROM rate_limits WHERE cache_key = :key')
                ->execute([':key' => $key]);
        } catch (\Throwable) {
            // Stil falen — reset is best-effort
        }
    }

    /**
     * Verwijder verlopen rate limit records (voor in cron-cleanup).
     * Geeft aantal verwijderde rijen terug.
     */
    public static function purgeExpired(int $windowSecs = 3600): int
    {
        try {
            $stmt = Database::getInstance()->prepare(
                'DELETE FROM rate_limits WHERE window_start < DATE_SUB(NOW(), INTERVAL :window SECOND)'
            );
            $stmt->execute([':window' => $windowSecs]);
            return $stmt->rowCount();
        } catch (\Throwable) {
            return 0;
        }
    }
}
