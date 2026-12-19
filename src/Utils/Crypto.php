<?php

declare(strict_types=1);

namespace GaragePro\Utils;

use GaragePro\Config\BootGuard;

/**
 * Encryptie-at-rest voor credentials (sodium secretbox).
 *
 * Sleutel: ENCRYPTION_KEY env (base64 32 bytes; container-env wint
 * van .env). In productie is ENCRYPTION_KEY verplicht (GP-062,
 * BootGuard weigert anders te starten) en versleutelt encrypt()
 * nooit meer met een afgeleide sleutel.
 *
 * Migratiepad voor legacy credentials die nog met de van
 * JWT_SECRET afgeleide sleutel versleuteld zijn: zet
 * ENCRYPTION_KEY (en laat JWT_SECRET voorlopig staan). decrypt()
 * probeert eerst ENCRYPTION_KEY en valt alleen bij het lézen
 * terug op de legacy-afleiding, zodat bestaande credentials
 * leesbaar blijven; elke nieuwe schrijf-actie versleutelt met
 * ENCRYPTION_KEY. Zodra alle credentials één keer herschreven
 * zijn (of de integraties opnieuw gekoppeld), kan JWT_SECRET
 * vrij roteren. In development/testing zonder ENCRYPTION_KEY
 * blijft de JWT-afleiding werken voor lokale data.
 *
 * Een gezette maar niet-base64-32-byte ENCRYPTION_KEY wordt via
 * SHA-256 genormaliseerd (BootGuard eist in productie minimaal
 * 32 tekens). Geen sleutel beschikbaar = harde fout, nooit een
 * hardcoded fallback.
 * Formaat: "enc:v1:" . base64(nonce . ciphertext). Plaintext
 * blijft leesbaar.
 */
class Crypto
{
    private const PREFIX = 'enc:v1:';

    private static function envValue(string $key): string
    {
        $value = getenv($key);
        if ($value === false || $value === '') {
            $value = (string) ($_ENV[$key] ?? '');
        }
        return $value;
    }

    private static function normalize(string $encryptionKey): string
    {
        $raw = base64_decode($encryptionKey, true);
        if ($raw !== false && strlen($raw) === SODIUM_CRYPTO_SECRETBOX_KEYBYTES) {
            return $raw;
        }
        return hash('sha256', $encryptionKey, true);
    }

    private static function legacyKey(): ?string
    {
        $secret = self::envValue('JWT_SECRET');
        if ($secret === '') {
            return null;
        }
        return hash('sha256', 'garagepro-encryption:' . $secret, true);
    }

    /**
     * Sleutel voor nieuwe encryptie. Productie zonder
     * ENCRYPTION_KEY is een harde fout (geen JWT-afleiding meer);
     * development/testing mag lokaal nog afleiden.
     */
    private static function encryptionKey(): string
    {
        $env = self::envValue('ENCRYPTION_KEY');
        if ($env !== '') {
            return self::normalize($env);
        }
        if (BootGuard::isProductionEnv(['APP_ENV' => self::envValue('APP_ENV')])) {
            throw new \RuntimeException(
                'ENCRYPTION_KEY niet gezet in productie: credentials '
                . 'worden niet meer met een van JWT_SECRET afgeleide '
                . 'sleutel versleuteld (GP-062)'
            );
        }
        $legacy = self::legacyKey();
        if ($legacy === null) {
            throw new \RuntimeException(
                'ENCRYPTION_KEY (of JWT_SECRET) niet gezet: credentials kunnen niet versleuteld worden'
            );
        }
        return $legacy;
    }

    public static function encrypt(?string $plain): ?string
    {
        if ($plain === null || $plain === '' || str_starts_with($plain, self::PREFIX)) {
            return $plain;
        }
        $nonce = random_bytes(SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
        $cipher = sodium_crypto_secretbox($plain, $nonce, self::encryptionKey());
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

        $candidates = [];
        $env = self::envValue('ENCRYPTION_KEY');
        if ($env !== '') {
            $candidates[] = self::normalize($env);
        }
        // Read-only legacy-fallback (migratiepad, zie class-doc):
        // alleen lezen met de JWT-afgeleide sleutel, nooit schrijven.
        $legacy = self::legacyKey();
        if ($legacy !== null && !in_array($legacy, $candidates, true)) {
            $candidates[] = $legacy;
        }
        foreach ($candidates as $key) {
            $plain = sodium_crypto_secretbox_open($cipher, $nonce, $key);
            if ($plain !== false) {
                return $plain;
            }
        }
        return null;
    }
}
