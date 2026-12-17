<?php

declare(strict_types=1);

namespace GaragePro\Core;

/**
 * RequestContext — static per-request state: trace_id, timing, authenticated user.
 *
 * Lifecycle:
 *   1. Router::dispatch()       → RequestContext::init($method, $path)
 *   2. AuthMiddleware::handle() → RequestContext::setUser($id, $role)
 *   3. Logger::log()            → RequestContext::get() pulls values into every log line
 *   4. Router::dispatch()       → RequestContext::durationMs() for the access log
 */
class RequestContext
{
    private static ?string $requestId   = null;
    private static float   $startedAt   = 0.0;
    private static string  $method      = '';
    private static string  $path        = '';
    private static ?int    $userId      = null;
    private static string  $userRole    = '';

    // ── Initialise at the very start of a request ───────────────────

    public static function init(string $method, string $path): void
    {
        self::$requestId = self::generateUuid();
        self::$startedAt = microtime(true);
        self::$method    = $method;
        self::$path      = $path;
        self::$userId    = null;
        self::$userRole  = '';
    }

    // ── Set after successful JWT validation ──────────────────────────

    public static function setUser(int $userId, string $role): void
    {
        self::$userId   = $userId;
        self::$userRole = $role;
    }

    // ── Accessors ────────────────────────────────────────────────────

    public static function requestId(): string
    {
        return self::$requestId ?? 'no-ctx';
    }

    public static function method(): string
    {
        return self::$method;
    }

    public static function path(): string
    {
        return self::$path;
    }

    public static function userId(): ?int
    {
        return self::$userId;
    }

    public static function userRole(): string
    {
        return self::$userRole;
    }

    /**
     * Elapsed milliseconds since init().
     */
    public static function durationMs(): float
    {
        if (self::$startedAt === 0.0) {
            return 0.0;
        }
        return round((microtime(true) - self::$startedAt) * 1000, 2);
    }

    /**
     * Snapshot for embedding in log entries.
     */
    public static function snapshot(): array
    {
        $snap = [
            'request_id' => self::requestId(),
            'method'     => self::$method,
            'path'       => self::$path,
        ];
        if (self::$userId !== null) {
            $snap['user_id']   = self::$userId;
            $snap['user_role'] = self::$userRole;
        }
        return $snap;
    }

    // ── Private helpers ──────────────────────────────────────────────

    private static function generateUuid(): string
    {
        $data    = random_bytes(16);
        $data[6] = chr((ord($data[6]) & 0x0f) | 0x40);
        $data[8] = chr((ord($data[8]) & 0x3f) | 0x80);
        return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($data), 4));
    }
}
