<?php

declare(strict_types=1);

namespace GaragePro\Config;

/**
 * Application Configuration
 *
 * Loads configuration from environment or defaults
 */
class Config
{
    /**
     * Applicatieversie = laatste release-tag (zonder v-prefix).
     * Enige bron van waarheid: composer.json, openapi.yaml,
     * e2e/package.json en README volgen deze constante;
     * VersionConsistencyTest bewaakt dat ze gelijk blijven.
     * Bij een release: eerst hier verhogen, dan de rest.
     */
    public const VERSION = '1.1.0';

    private static ?self $instance = null;
    private array $config = [];

    private function __construct()
    {
        $this->loadConfig();
    }

    public static function getInstance(): self
    {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    /**
     * Effectieve omgeving: container-env (getenv, gezet door
     * docker-compose) wint altijd van het .env-bestand dat
     * public/index.php in $_ENV laadt. Zo kan een verouderde .env
     * in de image nooit de compose-secrets overschrijven.
     *
     * @return array<string, string>
     */
    public static function env(): array
    {
        $env = [];
        foreach ($_ENV as $key => $value) {
            if (is_string($value)) {
                $env[(string) $key] = $value;
            }
        }
        foreach (
            [
            'APP_ENV', 'APP_DEBUG', 'APP_TIMEZONE', 'APP_URL', 'DEMO_MODE',
            'DB_HOST', 'DB_PORT', 'DB_NAME', 'DB_USER', 'DB_PASSWORD',
            'JWT_SECRET', 'JWT_EXPIRATION', 'ENCRYPTION_KEY',
            'CRON_SECRET', 'WEBHOOK_SECRET', 'TRUSTED_PROXIES', 'TRUST_CLOUDFLARE',
            'MAIL_DRIVER', 'MAIL_HOST', 'MAIL_PORT', 'MAIL_USERNAME',
            'MAIL_PASSWORD', 'MAIL_FROM_ADDRESS', 'MAIL_FROM_NAME',
            'FRONTEND_URL', 'API_BASE_URL', 'LOG_LEVEL',
            'GOOGLE_PROJECT_ID', 'GOOGLE_PROJECT_NUMBER',
            'GOOGLE_CLIENT_ID', 'GOOGLE_CLIENT_SECRET', 'GOOGLE_REDIRECT_URI',
            'IMPORT_INCOMING_DIR', 'LEGACY_IMPORT_SCRIPT',
            ] as $key
        ) {
            $value = getenv($key);
            if ($value !== false) {
                $env[$key] = $value;
            }
        }
        return $env;
    }

    private function loadConfig(): void
    {
        $env = self::env();
        BootGuard::assertProductionSecrets($env);
        // Database
        $this->config['database'] = [
            'host' => $env['DB_HOST'] ?? 'localhost',
            'port' => (int)($env['DB_PORT'] ?? 3306),
            'name' => $env['DB_NAME'] ?? 'garagepro',
            'user' => $env['DB_USER'] ?? 'root',
            'password' => $env['DB_PASSWORD'] ?? '',
            'charset' => 'utf8mb4',
        ];

        // Application
        $this->config['app'] = [
            'name' => 'GaragePro',
            'version' => self::VERSION,
            'environment' => $env['APP_ENV'] ?? 'development',
            'debug' => ($env['APP_DEBUG'] ?? 'false') === 'true',
            'timezone' => $env['APP_TIMEZONE'] ?? 'Europe/Brussels',
        ];

        // API
        $this->config['api'] = [
            'base_url' => $env['API_BASE_URL'] ?? 'http://localhost/api/v1',
            'version' => 'v1',
            'timeout' => 30,
            'max_retries' => 3,
        ];

        // JWT — require a strong secret, never use default in production
        $jwtSecret = $env['JWT_SECRET'] ?? null;
        if (empty($jwtSecret) || $jwtSecret === 'your-secret-key-change-in-production') {
            // Generate a persistent random secret if none configured
            $secretFile = dirname(__DIR__, 2) . '/.jwt_secret';
            if (file_exists($secretFile)) {
                $jwtSecret = trim((string) file_get_contents($secretFile));
            } else {
                $jwtSecret = bin2hex(random_bytes(32));
                @file_put_contents($secretFile, $jwtSecret);
                @chmod($secretFile, 0600);
            }
        }
        $this->config['jwt'] = [
            'secret' => $jwtSecret,
            'algorithm' => 'HS256',
            'expiration' => (int)($env['JWT_EXPIRATION'] ?? 3600), // 1 uur access token (refresh roteert)
            'refresh_expiration' => 2592000, // 30 dagen refresh token
        ];

        // CORS
        $frontendUrl = $env['FRONTEND_URL'] ?? 'https://garagepro.local';
        $devOrigins = ($env['APP_ENV'] ?? 'production') === 'development'
            ? ['http://localhost:3000', 'http://localhost:5173']
            : [];
        $this->config['cors'] = [
            'allowed_origins' => array_unique(array_filter(array_merge(
                [$frontendUrl],
                $devOrigins
            ))),
            'allowed_methods' => ['GET', 'POST', 'PUT', 'PATCH', 'DELETE', 'OPTIONS'],
            'allowed_headers' => ['Content-Type', 'Authorization', 'X-Request-ID'],
            'expose_headers' => ['X-Total-Count', 'X-Page-Count'],
            'max_age' => 86400,
        ];

        // Email
        $this->config['email'] = [
            'driver' => $env['MAIL_DRIVER'] ?? 'smtp',
            'host' => $env['MAIL_HOST'] ?? 'smtp.mailtrap.io',
            'port' => (int)($env['MAIL_PORT'] ?? 587),
            'username' => $env['MAIL_USERNAME'] ?? '',
            'password' => $env['MAIL_PASSWORD'] ?? '',
            'from_address' => $env['MAIL_FROM_ADDRESS'] ?? 'noreply@garagepro.local',
            'from_name' => $env['MAIL_FROM_NAME'] ?? 'GaragePro',
        ];

        // Logging
        $this->config['logging'] = [
            'level' => $env['LOG_LEVEL'] ?? 'INFO',
            'channel' => 'app',
            'path' => dirname(__DIR__, 2) . '/logs',
        ];

        // Security
        $this->config['security'] = [
            'cron_secret' => $env['CRON_SECRET'] ?? '',
            'webhook_secret' => $env['WEBHOOK_SECRET'] ?? '',
        ];

        // Pagination
        $this->config['pagination'] = [
            'default_per_page' => 50,
            'max_per_page' => 100,
        ];

        // Google Cloud
        $appUrl = $env['APP_URL'] ?? 'https://garagepro.local';
        $this->config['google'] = [
            'project_id' => $env['GOOGLE_PROJECT_ID'] ?? 'your-google-project',
            'project_number' => $env['GOOGLE_PROJECT_NUMBER'] ?? '000000000000',
            'client_id' => $env['GOOGLE_CLIENT_ID'] ?? '',
            'client_secret' => $env['GOOGLE_CLIENT_SECRET'] ?? '',
            'redirect_uri' => $env['GOOGLE_REDIRECT_URI']
                ?? ($appUrl . '/garagepro/api/v1/google/callback'),
            'app_url' => $appUrl,
            'application_name' => 'GaragePro Werkplaatsplanning',
        ];

        // Suppliers
        $this->config['suppliers'] = [
            'default_adapter' => 'mock',
            'retry_failed_orders' => true,
            'retry_interval' => 3600, // 1 hour
        ];
    }

    public function get(string $key, mixed $default = null): mixed
    {
        $keys = explode('.', $key);
        $value = $this->config;

        foreach ($keys as $k) {
            if (is_array($value) && isset($value[$k])) {
                $value = $value[$k];
            } else {
                return $default;
            }
        }

        return $value;
    }

    public function set(string $key, mixed $value): void
    {
        $keys = explode('.', $key);
        $config = &$this->config;

        foreach ($keys as $k) {
            if (!is_array($config)) {
                return;
            }
            if (!isset($config[$k])) {
                $config[$k] = [];
            }
            $config = &$config[$k];
        }

        $config = $value;
    }

    public function all(): array
    {
        return $this->config;
    }

    public function isProduction(): bool
    {
        return $this->get('app.environment') === 'production';
    }

    public function isDevelopment(): bool
    {
        return $this->get('app.environment') === 'development';
    }

    public function isDebug(): bool
    {
        return $this->get('app.debug') === true;
    }
}
