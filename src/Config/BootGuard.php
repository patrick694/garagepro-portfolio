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

    /** Publiek bekende demo-login uit de seed (README/seed_demo.sql). */
    public const DEMO_ADMIN_EMAIL = 'admin@garagepro.local';
    private const DEMO_ADMIN_PASSWORD = 'demo1234';

    /** @param array<string, mixed> $env */
    public static function isDemoMode(array $env): bool
    {
        return in_array(
            strtolower(trim((string) ($env['DEMO_MODE'] ?? ''))),
            ['1', 'true', 'yes', 'on'],
            true
        );
    }

    /**
     * Echte productie: APP_ENV=production zónder DEMO_MODE.
     * De publieke demo draait ook production, maar met DEMO_MODE
     * en fictieve data — daar blijft de demo-login werken.
     *
     * @param array<string, mixed> $env
     */
    public static function isRealProduction(array $env): bool
    {
        return ($env['APP_ENV'] ?? 'development') === 'production'
            && !self::isDemoMode($env);
    }

    /**
     * Fail-closed: in echte productie mag niemand inloggen met
     * het publiek bekende demo-wachtwoord (ook niet om via een
     * must-change-flow het account over te nemen). De operator
     * zet eerst via de server een eigen (tijdelijk) wachtwoord.
     *
     * @param array<string, mixed> $env
     */
    public static function demoCredentialBlocked(array $env, string $password): bool
    {
        return self::isRealProduction($env)
            && hash_equals(self::DEMO_ADMIN_PASSWORD, $password);
    }

    /**
     * must_change_password wordt alleen in echte productie
     * afgedwongen (restricted token, alleen wachtwoord wijzigen);
     * dev/demo blijven volledig werken met de demo-login.
     *
     * @param array<string, mixed> $env
     */
    public static function passwordChangeRequired(array $env, bool $mustChange): bool
    {
        return $mustChange && self::isRealProduction($env);
    }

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
        // Expliciete demo-uitzondering: de publieke demo draait
        // APP_ENV=production met DEMO_MODE=true en fictieve data;
        // zwakke/korte demo-secrets zijn daar bewust toegestaan
        // (de DemoMode-guard beschermt de gevaarlijke acties).
        // Lege JWT blijft ook in demo een harde fout.
        $demo = self::isDemoMode($env);
        if ($demo) {
            return;
        }
        foreach (self::SECRET_KEYS as $key) {
            $value = (string) ($env[$key] ?? '');
            if ($value !== '' && preg_match(self::WEAK_PATTERN, $value) === 1) {
                throw new \RuntimeException(
                    "{$key} bevat een demo/placeholder-waarde in productie; vervang door een echte secret"
                );
            }
        }
        // Minimumlengtes / niet-leeg in echte productie.
        $minimums = [
            'JWT_SECRET' => 32,
            'CRON_SECRET' => 16,
            'WEBHOOK_SECRET' => 16,
            'ENCRYPTION_KEY' => 32,
        ];
        foreach ($minimums as $key => $min) {
            $value = (string) ($env[$key] ?? '');
            // WEBHOOK/ENCRYPTION zijn optioneel (Crypto valt dan
            // terug op JWT-afleiding), maar áls ze gezet zijn
            // moeten ze sterk genoeg zijn.
            $optional = in_array($key, ['WEBHOOK_SECRET', 'ENCRYPTION_KEY'], true);
            if ($value === '' && $optional) {
                continue;
            }
            if (strlen($value) < $min) {
                throw new \RuntimeException(
                    "{$key} is te kort of leeg in productie (minimaal {$min} tekens)"
                );
            }
        }
        if ((string) ($env['DB_PASSWORD'] ?? '') === '') {
            throw new \RuntimeException('DB_PASSWORD ontbreekt in productie');
        }
    }
}
