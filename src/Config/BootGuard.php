<?php

declare(strict_types=1);

namespace GaragePro\Config;

/**
 * Boot-guard: in productie nooit starten met demo/placeholder-secrets
 * (bv. de waarden uit .env.example). Faalt gesloten met een duidelijke
 * melding in plaats van stil met bekende secrets te draaien.
 */
class BootGuard
{
    /** @var string[] */
    private const SECRET_KEYS = [
        'JWT_SECRET',
        'DB_PASSWORD',
        'CRON_SECRET',
        'WEBHOOK_SECRET',
        'ENCRYPTION_KEY',
    ];

    private const WEAK_PATTERN = '/demo|change[-_ ]?me|example|placeholder|your-secret|garagepro-dev/i';

    /**
     * @param array<string, mixed> $env
     */
    public static function assertProductionSecrets(array $env): void
    {
        if (($env['APP_ENV'] ?? 'development') !== 'production') {
            return;
        }
        $jwt = (string) ($env['JWT_SECRET'] ?? '');
        if ($jwt === '') {
            throw new \RuntimeException(
                'JWT_SECRET ontbreekt in productie (zet een sterke, unieke secret)'
            );
        }
        foreach (self::SECRET_KEYS as $key) {
            $value = (string) ($env[$key] ?? '');
            if ($value !== '' && preg_match(self::WEAK_PATTERN, $value) === 1) {
                throw new \RuntimeException(
                    "{$key} bevat een demo/placeholder-waarde in productie; vervang door een echte secret"
                );
            }
        }
    }
}
