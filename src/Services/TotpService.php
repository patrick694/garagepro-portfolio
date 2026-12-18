<?php

declare(strict_types=1);

namespace GaragePro\Services;

/**
 * TotpService — pure RFC 4226/6238 TOTP (SHA-1, 6 cijfers, 30s),
 * compatibel met Google/Microsoft Authenticator en 1Password.
 * Geen DB, geen externe library: volledig unit-testbaar.
 */
class TotpService
{
    public const PERIOD = 30;
    public const DIGITS = 6;
    private const BASE32_ALPHABET = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';

    /** Nieuw secret: 20 random bytes, base32 zonder padding (32 tekens). */
    public static function generateSecret(): string
    {
        return self::base32Encode(random_bytes(20));
    }

    /** Base32 (RFC 4648, hoofdletters, zonder '='-padding). */
    public static function base32Encode(string $binary): string
    {
        $bits = 0;
        $value = 0;
        $out = '';
        foreach (str_split($binary) as $char) {
            $value = ($value << 8) | ord($char);
            $bits += 8;
            while ($bits >= 5) {
                $bits -= 5;
                $out .= self::BASE32_ALPHABET[($value >> $bits) & 31];
            }
        }
        if ($bits > 0) {
            $out .= self::BASE32_ALPHABET[($value << (5 - $bits)) & 31];
        }
        return $out;
    }

    /** Base32-decode; null bij ongeldige tekens. */
    public static function base32Decode(string $encoded): ?string
    {
        $encoded = strtoupper(rtrim(trim($encoded), '='));
        if ($encoded === '' || preg_match('/^[A-Z2-7]+$/', $encoded) !== 1) {
            return null;
        }
        $bits = 0;
        $value = 0;
        $out = '';
        foreach (str_split($encoded) as $char) {
            $pos = strpos(self::BASE32_ALPHABET, $char);
            if ($pos === false) {
                return null;
            }
            $value = ($value << 5) | $pos;
            $bits += 5;
            if ($bits >= 8) {
                $bits -= 8;
                $out .= chr(($value >> $bits) & 0xFF);
            }
        }
        return $out;
    }

    /** TOTP-code voor een tijdstip (default nu). */
    public static function codeAt(string $secret, ?int $timestamp = null): ?string
    {
        $counter = intdiv($timestamp ?? time(), self::PERIOD);
        return self::codeForCounter($secret, $counter);
    }

    public static function codeForCounter(string $secret, int $counter): ?string
    {
        $key = self::base32Decode($secret);
        if ($key === null || $key === '') {
            return null;
        }
        // 8-byte big-endian counter (RFC 4226).
        $binaryCounter = pack('N*', intdiv($counter, 4294967296), $counter % 4294967296);
        $hash = hash_hmac('sha1', $binaryCounter, $key, true);
        $offset = ord($hash[19]) & 0x0F;
        $binary = ((ord($hash[$offset]) & 0x7F) << 24)
            | ((ord($hash[$offset + 1]) & 0xFF) << 16)
            | ((ord($hash[$offset + 2]) & 0xFF) << 8)
            | (ord($hash[$offset + 3]) & 0xFF);
        return str_pad((string) ($binary % (10 ** self::DIGITS)), self::DIGITS, '0', STR_PAD_LEFT);
    }

    /**
     * Verifieer een code met ±$window perioden klokafwijking.
     * Geeft de gematchte counter terug (voor replay-bescherming:
     * een counter <= laatst gebruikte mag nooit opnieuw slagen),
     * of null bij geen match.
     */
    public static function verify(string $secret, string $code, ?int $timestamp = null, int $window = 1): ?int
    {
        $code = preg_replace('/\s+/', '', trim($code)) ?? '';
        if (preg_match('/^\d{' . self::DIGITS . '}$/', $code) !== 1) {
            return null;
        }
        $counter = intdiv($timestamp ?? time(), self::PERIOD);
        for ($i = -$window; $i <= $window; $i++) {
            $expected = self::codeForCounter($secret, $counter + $i);
            if ($expected !== null && hash_equals($expected, $code)) {
                return $counter + $i;
            }
        }
        return null;
    }

    /** otpauth://-URL voor QR-code in authenticator-apps. */
    public static function otpauthUrl(string $issuer, string $account, string $secret): string
    {
        $label = rawurlencode($issuer) . ':' . rawurlencode($account);
        $query = http_build_query([
            'secret' => $secret,
            'issuer' => $issuer,
            'algorithm' => 'SHA1',
            'digits' => self::DIGITS,
            'period' => self::PERIOD,
        ]);
        return "otpauth://totp/{$label}?{$query}";
    }

    /**
     * Recovery codes: 10 codes van 12 tekens (XXXX-XXXX-XXXX) uit een
     * ondubbelzinnig alfabet (geen 0/O/1/I). Alleen de hash wordt
     * bewaard; de plaintext wordt één keer getoond bij generatie.
     *
     * @return string[]
     */
    public static function generateRecoveryCodes(int $count = 10): array
    {
        $alphabet = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
        $codes = [];
        while (count($codes) < $count) {
            $raw = '';
            for ($i = 0; $i < 12; $i++) {
                $raw .= $alphabet[random_int(0, strlen($alphabet) - 1)];
            }
            $code = implode('-', str_split($raw, 4));
            if (!in_array($code, $codes, true)) {
                $codes[] = $code;
            }
        }
        return $codes;
    }

    /** Normaliseer een ingevoerde recovery code (hoofdletters, streepjes). */
    public static function normalizeRecoveryCode(string $code): string
    {
        $clean = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', trim($code)) ?? '');
        if (strlen($clean) !== 12) {
            return $clean;
        }
        return implode('-', str_split($clean, 4));
    }

    public static function isRecoveryCodeFormat(string $code): bool
    {
        return preg_match('/^[A-Z2-9]{4}-[A-Z2-9]{4}-[A-Z2-9]{4}$/', self::normalizeRecoveryCode($code)) === 1;
    }

    public static function hashRecoveryCode(string $code): string
    {
        return hash('sha256', self::normalizeRecoveryCode($code));
    }
}
