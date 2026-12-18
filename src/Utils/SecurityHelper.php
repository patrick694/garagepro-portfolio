<?php

declare(strict_types=1);

namespace GaragePro\Utils;

/**
 * Security Helper - Provides security-related utilities
 */
class SecurityHelper
{
    /**
     * Sanitize string input
     */
    public static function sanitize(string $input): string
    {
        // Remove null bytes
        $input = str_replace("\0", '', $input);

        // Trim whitespace
        $input = trim($input);

        // Escape special characters
        return htmlspecialchars($input, ENT_QUOTES, 'UTF-8');
    }

    /**
     * Validate CSRF token
     */
    public static function validateCsrfToken(string $token): bool
    {
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }
        if (!isset($_SESSION['csrf_token'])) {
            return false;
        }

        return hash_equals($_SESSION['csrf_token'], $token);
    }

    /**
     * Generate CSRF token
     */
    public static function generateCsrfToken(): string
    {
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }
        if (!isset($_SESSION['csrf_token'])) {
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        }

        return $_SESSION['csrf_token'];
    }

    /**
     * Hash password securely
     */
    public static function hashPassword(string $password): string
    {
        return password_hash($password, PASSWORD_BCRYPT, ['cost' => 12]);
    }

    /**
     * Verify password
     */
    public static function verifyPassword(string $password, string $hash): bool
    {
        return password_verify($password, $hash);
    }

    /**
     * Generate secure random token
     */
    public static function generateToken(int $length = 64): string
    {
        return bin2hex(random_bytes(max(1, intdiv($length, 2))));
    }

    /**
     * Generate request ID for tracing
     */
    public static function generateRequestId(): string
    {
        return uniqid('req_', true) . '_' . time();
    }

    /**
     * Validate email
     */
    public static function isValidEmail(string $email): bool
    {
        return (bool)filter_var($email, FILTER_VALIDATE_EMAIL);
    }

    /**
     * Validate IP address
     */
    public static function isValidIp(string $ip): bool
    {
        return (bool)filter_var($ip, FILTER_VALIDATE_IP);
    }

    /**
     * Get client IP address
     */
    public static function getClientIp(): string
    {
        $remote = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
        $trusted = array_filter(array_map('trim', explode(',', $_ENV['TRUSTED_PROXIES'] ?? '')));
        if (in_array($remote, $trusted, true)) {
            if (!empty($_SERVER['HTTP_CF_CONNECTING_IP']) && self::isValidIp($_SERVER['HTTP_CF_CONNECTING_IP'])) {
                return $_SERVER['HTTP_CF_CONNECTING_IP'];
            }
            if (!empty($_SERVER['HTTP_X_FORWARDED_FOR'])) {
                $ips = explode(',', $_SERVER['HTTP_X_FORWARDED_FOR']);
                $first = trim($ips[0]);
                if (self::isValidIp($first)) {
                    return $first;
                }
            }
        }
        return $remote;
    }

    /**
     * Rate limit check — delegeert naar RateLimiter (DB-backed, atomisch).
     *
     * Behoudt de oorspronkelijke bool-signatuur voor backward compatibility.
     * Gebruik RateLimiter::check() direct voor toegang tot Retry-After info.
     */
    public static function checkRateLimit(string $key, int $maxRequests = 60, int $window = 60): bool
    {
        [$allowed] = RateLimiter::check($key, $maxRequests, $window);
        return $allowed;
    }

    /**
     * Validate origin for CORS
     */
    public static function isValidOrigin(string $origin, array $allowedOrigins): bool
    {
        return in_array($origin, $allowedOrigins, true);
    }

    /**
     * Sanitize SQL like (though should use prepared statements)
     */
    public static function escapeSqlLike(string $value): string
    {
        return addcslashes($value, '\\%_');
    }

    /**
     * Validate JSON Web Token format
     */
    public static function isValidJwtFormat(string $token): bool
    {
        // JWT format: header.payload.signature
        $parts = explode('.', $token);
        return count($parts) === 3 && !empty($parts[0]) && !empty($parts[1]) && !empty($parts[2]);
    }

    /**
     * Get secure headers
     */
    public static function getSecurityHeaders(): array
    {
        return [
            'X-Content-Type-Options' => 'nosniff',
            'X-Frame-Options' => 'DENY',
            'X-XSS-Protection' => '1; mode=block',
            'Referrer-Policy' => 'strict-origin-when-cross-origin',
            'Permissions-Policy' => 'geolocation=(), microphone=(), camera=()',
            'Strict-Transport-Security' => 'max-age=31536000; includeSubDomains',
            'Content-Security-Policy' => "default-src 'self'; script-src 'self'; style-src 'self' 'unsafe-inline'; img-src 'self' data: https:;",
        ];
    }
}
