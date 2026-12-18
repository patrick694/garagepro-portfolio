<?php

declare(strict_types=1);

namespace GaragePro\Utils;

/**
 * Encryptie-at-rest voor credentials (sodium secretbox).
 * Sleutel: ENCRYPTION_KEY env (base64 32 bytes) of afgeleid van JWT_SECRET.
 * Formaat: "enc:v1:" . base64(nonce . ciphertext). Plaintext blijft leesbaar.
 */
class Crypto
{
    private const PREFIX = 'enc:v1:';

    private static function key(): string
    {
        $env = $_ENV['ENCRYPTION_KEY'] ?? '';
        if ($env !== '') {
            $raw = base64_decode($env, true);
            if ($raw !== false && strlen($raw) === SODIUM_CRYPTO_SECRETBOX_KEYBYTES) {
                return $raw;
            }
            return hash('sha256', $env, true);
        }
        $secret = $_ENV['JWT_SECRET'] ?? 'garagepro-dev-secret';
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
