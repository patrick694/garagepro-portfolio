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
     * Whitelist van niet-productie-omgevingen (GP-054, fail-closed):
     * alleen exact deze APP_ENV-waarden (case/whitespace-genormaliseerd)
     * schakelen de productie-guards uit. Alles anders — 'prod',
     * 'Production' mét typefout-varianten, 'staging', leeg of
     * ontbrekend — geldt als productie, zodat één typefout in de env
     * nooit stil BootGuard/demo-login-blok/must-change uitzet.
     *
     * @var string[]
     */
    private const NON_PRODUCTION_ENVS = ['development', 'testing'];

    /** @param array<string, mixed> $env */
    public static function normalizedEnv(array $env): string
    {
        return strtolower(trim((string) ($env['APP_ENV'] ?? '')));
    }

    /** @param array<string, mixed> $env */
    public static function isProductionEnv(array $env): bool
    {
        return !in_array(self::normalizedEnv($env), self::NON_PRODUCTION_ENVS, true);
    }

    /** @param array<string, mixed> $env */
    public static function isDevelopmentEnv(array $env): bool
    {
        return self::normalizedEnv($env) === 'development';
    }

    /**
     * Echte productie: productie-omgeving (fail-closed whitelist
     * hierboven) zónder DEMO_MODE. De publieke demo draait ook
     * production, maar met DEMO_MODE en fictieve data — daar blijft
     * de demo-login werken.
     *
     * @param array<string, mixed> $env
     */
    public static function isRealProduction(array $env): bool
    {
        return self::isProductionEnv($env) && !self::isDemoMode($env);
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
        if (!self::isProductionEnv($env)) {
            return;
        }
        $jwt = (string) ($env['JWT_SECRET'] ?? '');
        if ($jwt === '') {
            throw new \RuntimeException(
                'JWT_SECRET ontbreekt in productie (zet een sterke, unieke secret)'
            );
        }
        // GP-062: ENCRYPTION_KEY is verplicht in elke
        // productie-omgeving, óók de demo-stack (APP_ENV=production
        // + DEMO_MODE). Zonder eigen sleutel werden credentials
        // versleuteld met een van JWT_SECRET afgeleide sleutel:
        // JWT-rotatie maakte ze dan onleesbaar en één gelekte
        // JWT-secret ontgrendelde alle credentials. Fail-closed.
        $encryptionKey = (string) ($env['ENCRYPTION_KEY'] ?? '');
        if (
            strlen($encryptionKey) < 32
            || preg_match(self::WEAK_PATTERN, $encryptionKey) === 1
        ) {
            throw new \RuntimeException(
                'ENCRYPTION_KEY ontbreekt of is te zwak in productie '
                . '(verplicht, minimaal 32 tekens; base64 van 32 '
                . 'random bytes aanbevolen)'
            );
        }
        // Expliciete demo-uitzondering: de publieke demo draait
        // APP_ENV=production met DEMO_MODE=true en fictieve data;
        // zwakke/korte demo-secrets zijn daar bewust toegestaan
        // (de DemoMode-guard beschermt de gevaarlijke acties).
        // Lege JWT en ontbrekende ENCRYPTION_KEY blijven ook in
        // demo een harde fout (hierboven).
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
            // Alleen WEBHOOK_SECRET is optioneel (webhooks worden
            // dan fail-closed geweigerd); ENCRYPTION_KEY is
            // verplicht (GP-062, hierboven al gecontroleerd).
            $optional = $key === 'WEBHOOK_SECRET';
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

    /**
     * Effectieve JWT-secret. De .jwt_secret-bestandsfallback (een
     * persistent gegenereerde secret in de repo-root) bestaat
     * alleen in expliciete development, zodat een lokale checkout
     * zonder .env toch draait. Daarbuiten — testing, productie en
     * elke onbekende APP_ENV (fail-closed whitelist) — is een
     * ontbrekende of placeholder JWT_SECRET een harde fout: een
     * stil gegenereerd bestand in een productie-image zou tokens
     * onvoorspelbaar maken en bij een rebuild alle sessies breken
     * zonder dat de operator het merkt.
     *
     * @param array<string, mixed> $env
     */
    public static function jwtSecret(array $env, string $secretFile): string
    {
        $secret = (string) ($env['JWT_SECRET'] ?? '');
        if ($secret !== '' && $secret !== 'your-secret-key-change-in-production') {
            return $secret;
        }
        if (!self::isDevelopmentEnv($env)) {
            throw new \RuntimeException(
                'JWT_SECRET ontbreekt (alleen in development wordt een '
                . 'lokale .jwt_secret gegenereerd; zet JWT_SECRET in de omgeving)'
            );
        }
        if (file_exists($secretFile)) {
            $stored = trim((string) file_get_contents($secretFile));
            if ($stored !== '') {
                return $stored;
            }
        }
        $generated = bin2hex(random_bytes(32));
        @file_put_contents($secretFile, $generated);
        @chmod($secretFile, 0600);
        return $generated;
    }
}
