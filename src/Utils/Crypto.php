<?php

declare(strict_types=1);

namespace GaragePro\Utils;

/**
 * Encryptie-at-rest voor credentials (sodium secretbox).
 * Sleutel: ENCRYPTION_KEY env (base64 32 bytes; container-env wint
 * van .env). Zonder ENCRYPTION_KEY wordt afgeleid van JWT_SECRET
 * (backcompat voor bestaande data; zet ENCRYPTION_KEY zodat
 * JWT-rotatie credentials niet onleesbaar maakt). Een gezette maar
 * niet-base64-32-byte ENCRYPTION_KEY wordt via SHA-256 genormaliseerd
 * (BootGuard eist in productie minimaal 32 tekens).
 * Geen van beide gezet = harde fout, nooit een hardcoded fallback.
 * Formaat: "enc:v1:" . base64(nonce . ciphertext). Plaintext blijft leesbaar.
 */
class Crypto
{
    private const PREFIX = 'enc:v1:';

    private static function key(): string
    {
        $env = getenv('ENCRYPTION_KEY');
        if ($env === false || $env === '') {
            $env = (string) ($_ENV['ENCRYPTION_KEY'] ?? '');
        }
        if ($env !== '') {
            $raw = base64_decode($env, true);
            if ($raw !== false && strlen($raw) === SODIUM_CRYPTO_SECRETBOX_KEYBYTES) {
                return $raw;
            }
            return hash('sha256', $env, true);
        }
        $secret = getenv('JWT_SECRET');
        if ($secret === false || $secret === '') {
            $secret = (string) ($_ENV['JWT_SECRET'] ?? '');
        }
        if ($secret === '') {
            throw new \RuntimeException(
                'ENCRYPTION_KEY (of JWT_SECRET) niet gezet: credentials kunnen niet versleuteld worden'
            );
        }
        return hash('sha256', 'garagepro-encryption:' . $secret, true);
    }

    public static function encrypt(?string $plain): ?string
    {
        if ($plain === null || $plain === '' || str_starts_with($plain, self::PREFIX)) {
            return $plain;
        }
        $nonce = random_bytes(SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
        $cipher = sodium_crypto_secretbox($plain, $nonce, self::key());
        return self::PREFIX . base64_encode($nonce . $cipher);
    }

    public static function decrypt(?string $value): ?string
    {
        if ($value === null || !str_starts_with($value, self::PREFIX)) {
            return $value;
        }
        $raw = base64_decode(substr($value, strlen(self::PREFIX)), true);
        if ($raw === false || strlen($raw) <= SODIUM_CRYPTO_SECRETBOX_NONCEBYTES) {
            return null;
        }
        $nonce = substr($raw, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
        $cipher = substr($raw, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
        $plain = sodium_crypto_secretbox_open($cipher, $nonce, self::key());
        return $plain === false ? null : $plain;
    }
}
