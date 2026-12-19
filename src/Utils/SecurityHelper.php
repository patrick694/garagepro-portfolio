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
     * Get client IP address.
     *
     * X-Forwarded-For telt alleen als de directe peer (REMOTE_ADDR)
     * een vertrouwde proxy is (TRUSTED_PROXIES: komma-lijst van IPs
     * en/of CIDRs, bv. het docker-netwerk van de demo-sidecar).
     * De keten wordt van rechts naar links afgelopen: vertrouwde
     * hops worden overgeslagen, de eerste niet-vertrouwde hop is de
     * client. Zo kan een client geen IP spoofen door zelf een
     * XFF-header mee te sturen (die komt links van de echte hop).
     *
     * CF-Connecting-IP telt alleen met TRUST_CLOUDFLARE=true: achter
     * een niet-Cloudflare proxy (bv. Tailscale Funnel) kan de client
     * die header zelf zetten en zo rate-limits/audit-IP spoofen.
     */
    public static function getClientIp(): string
    {
        $remote = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
        $trustedRaw = getenv('TRUSTED_PROXIES');
        if ($trustedRaw === false || $trustedRaw === '') {
            $trustedRaw = (string) ($_ENV['TRUSTED_PROXIES'] ?? '');
        }
        $trusted = array_values(array_filter(array_map('trim', explode(',', $trustedRaw))));
        return self::resolveClientIp(
            is_string($remote) ? $remote : '0.0.0.0',
            isset($_SERVER['HTTP_X_FORWARDED_FOR']) && is_string($_SERVER['HTTP_X_FORWARDED_FOR'])
                ? $_SERVER['HTTP_X_FORWARDED_FOR'] : null,
            isset($_SERVER['HTTP_CF_CONNECTING_IP']) && is_string($_SERVER['HTTP_CF_CONNECTING_IP'])
                ? $_SERVER['HTTP_CF_CONNECTING_IP'] : null,
            $trusted,
            self::trustCloudflare()
        );
    }

    private static function trustCloudflare(): bool
    {
        $raw = getenv('TRUST_CLOUDFLARE');
        if ($raw === false || $raw === '') {
            $raw = (string) ($_ENV['TRUST_CLOUDFLARE'] ?? '');
        }
        return in_array(strtolower(trim($raw)), ['1', 'true', 'yes', 'on'], true);
    }

    /**
     * Pure client-IP-resolutie (testbaar).
     *
     * @param string[] $trusted IPs en/of CIDRs van vertrouwde proxies
     */
    public static function resolveClientIp(
        string $remote,
        ?string $forwardedFor,
        ?string $cfConnectingIp,
        array $trusted,
        bool $trustCloudflare = false
    ): string {
        if (!self::isTrustedProxy($remote, $trusted)) {
            return $remote;
        }
        // Alleen in expliciete Cloudflare-modus: anders is deze
        // header client-gecontroleerd zodra er een trusted private
        // proxy (Tailscale/docker) tussen zit.
        if ($trustCloudflare && $cfConnectingIp !== null && self::isValidIp($cfConnectingIp)) {
            return $cfConnectingIp;
        }
        if ($forwardedFor === null || trim($forwardedFor) === '') {
            return $remote;
        }
        $chain = array_map('trim', explode(',', $forwardedFor));
        foreach ($chain as $hop) {
            if (!self::isValidIp($hop)) {
                return $remote; // kapotte/gespoofde keten: negeer XFF
            }
        }
        $chain[] = $remote;
        for ($i = count($chain) - 1; $i >= 0; $i--) {
            if (!self::isTrustedProxy($chain[$i], $trusted)) {
                return $chain[$i];
            }
        }
        return $chain[0];
    }

    /** @param string[] $trusted */
    public static function isTrustedProxy(string $ip, array $trusted): bool
    {
        foreach ($trusted as $entry) {
            if ($entry === $ip) {
                return true;
            }
            if (str_contains($entry, '/') && self::ipInCidr($ip, $entry)) {
                return true;
            }
        }
        return false;
    }

    private static function ipInCidr(string $ip, string $cidr): bool
    {
        [$network, $prefix] = array_pad(explode('/', $cidr, 2), 2, '');
        $ipBin = inet_pton($ip);
        $netBin = inet_pton($network);
        if ($ipBin === false || $netBin === false || strlen($ipBin) !== strlen($netBin)) {
            return false;
        }
        $bits = (int) $prefix;
        if ($bits < 0 || $bits > strlen($ipBin) * 8) {
            return false;
        }
        $bytes = intdiv($bits, 8);
        if ($bytes > 0 && substr($ipBin, 0, $bytes) !== substr($netBin, 0, $bytes)) {
            return false;
        }
        $rest = $bits % 8;
        if ($rest === 0) {
            return true;
        }
        $mask = (0xFF << (8 - $rest)) & 0xFF;
        return (ord($ipBin[$bytes]) & $mask) === (ord($netBin[$bytes]) & $mask);
    }

    /**
     * Rate limit check — delegeert naar RateLimiter (DB-backed, atomisch).
     *
     * Behoudt de oorspronkelijke bool-signatuur voor backward compatibility.
     * Gebruik RateLimiter::check() direct voor toegang tot Retry-After info.
     */
    public static function checkRateLimit(string $key, int $maxRequests = 60, int $window = 60): bool
    {
        // Alleen auth/portal-callers gebruiken deze helper: fail-closed.
        [$allowed] = RateLimiter::check($key, $maxRequests, $window, failClosed: true);
        return $allowed;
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
     * Enige CORS-implementatie voor index.php (OPTIONS-preflight)
     * en Response (API-responses). Eerder zetten beide lagen hun
     * eigen headers en waren ze al gedrift: de preflight stond
     * X-Cron-Key toe, de echte response niet. Alleen een exact
     * toegestane origin krijgt Allow-*-headers; Vary: Origin
     * staat er altijd bij zodra er een Origin-header is, zodat
     * caches nooit een antwoord voor een andere origin serveren.
     *
     * @param string[] $allowedOrigins
     * @return array<string, string>
     */
    public static function corsHeaders(?string $origin, array $allowedOrigins): array
    {
        if ($origin === null || $origin === '') {
            return [];
        }
        $headers = ['Vary' => 'Origin'];
        if (!in_array($origin, $allowedOrigins, true)) {
            return $headers;
        }
        return array_merge($headers, [
            'Access-Control-Allow-Origin' => $origin,
            'Access-Control-Allow-Methods' => 'GET, POST, PUT, PATCH, DELETE, OPTIONS',
            'Access-Control-Allow-Headers' => 'Content-Type, Authorization, X-Request-ID, X-Cron-Key',
            'Access-Control-Allow-Credentials' => 'true',
            'Access-Control-Max-Age' => '86400',
        ]);
    }

    /**
     * Get secure headers
     */
    public static function getSecurityHeaders(): array
    {
        // Geen X-XSS-Protection: deprecated en in oude browsers juist
        // een XSS-vector; de CSP dekt dit. frame/base/form 'none':
        // API-responses (JSON/PDF/CSV) horen nooit geframed of als
        // formulier-doel gebruikt te worden.
        return [
            'X-Content-Type-Options' => 'nosniff',
            'X-Frame-Options' => 'DENY',
            'Referrer-Policy' => 'strict-origin-when-cross-origin',
            'Permissions-Policy' => 'geolocation=(), microphone=(), camera=(), payment=(), usb=(), bluetooth=(), midi=(), magnetometer=(), gyroscope=(), accelerometer=(), interest-cohort=()',
            'Strict-Transport-Security' => 'max-age=31536000; includeSubDomains',
            'Content-Security-Policy' => "default-src 'self'; script-src 'self'; "
                . "style-src 'self'; img-src 'self' data: https:; "
                . "object-src 'none'; worker-src 'none'; "
                . "frame-ancestors 'none'; base-uri 'none'; form-action 'none'",
        ];
    }
}
