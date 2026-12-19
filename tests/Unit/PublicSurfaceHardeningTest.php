<?php

declare(strict_types=1);

namespace GaragePro\Tests\Unit;

use GaragePro\Controllers\ImportLegacyController;
use GaragePro\Core\Request;
use GaragePro\Utils\SecurityHelper;
use PHPUnit\Framework\TestCase;

/**
 * Externe audit, publieke oppervlakte:
 *
 * 1. Elke route onder /api/v1/public/, /automation/, /jobs/ en
 *    /webhooks/ slaat de Router-auth over (prefix in
 *    Router::$publicRoutes) en moet dus zélf authenticeren, of
 *    expliciet als anoniem geclassificeerd zijn met reden.
 *    Deny-unless-declared: een nieuwe route onder deze prefixes
 *    laat deze test falen tot ze hieronder geclassificeerd is én
 *    de handler het gedeclareerde mechanisme echt aanroept.
 * 2. CORS heeft één implementatie (SecurityHelper::corsHeaders)
 *    voor index.php (preflight) en Response (API-responses),
 *    inclusief X-Cron-Key; geen drift meer tussen beide.
 * 3. ImportLegacyController zit achter LEGACY_IMPORT_ENABLED:
 *    default uit in productie/demo, aan in development/testing,
 *    expliciet aan/uit wint altijd.
 */
class PublicSurfaceHardeningTest extends TestCase
{
    /**
     * "METHOD /template" => [handler, mechanisme-marker in de
     * handler-methode, reden/classificatie]
     *
     * @var array<string, array{0: string, 1: string, 2: string}>
     */
    private const CLASSIFICATION = [
        // Automation: cron-key (X-Cron-Key, hash_equals) of admin-JWT.
        'GET /api/v1/automation/status' => ['AutomationController@status', 'verifyCronOrAuth', 'cron-key of admin-JWT'],
        'POST /api/v1/automation/run' => ['AutomationController@runAll', 'verifyCronOrAuth', 'cron-key of admin-JWT'],
        'POST /api/v1/automation/keuring-reminders' => ['AutomationController@keuringReminders', 'verifyCronOrAuth', 'cron-key of admin-JWT'],
        'POST /api/v1/automation/overdue-invoices' => ['AutomationController@overdueInvoices', 'verifyCronOrAuth', 'cron-key of admin-JWT'],
        'POST /api/v1/automation/contract-expiry' => ['AutomationController@contractExpiry', 'verifyCronOrAuth', 'cron-key of admin-JWT'],
        'POST /api/v1/automation/low-stock' => ['AutomationController@lowStock', 'verifyCronOrAuth', 'cron-key of admin-JWT'],
        'POST /api/v1/automation/backup' => ['AutomationController@backup', 'verifyCronOrAuth', 'cron-key of admin-JWT'],
        'POST /api/v1/automation/cleanup' => ['AutomationController@cleanup', 'verifyCronOrAuth', 'cron-key of admin-JWT'],
        // Jobs: cron-key of admin-JWT via authorize().
        'POST /api/v1/jobs/work' => ['JobWorkerController@work', 'authorize()', 'cron-key of admin-JWT'],
        'POST /api/v1/jobs/work/{queue}' => ['JobWorkerController@workQueue', 'authorize()', 'cron-key of admin-JWT'],
        'GET /api/v1/jobs/stats' => ['JobWorkerController@stats', 'authorize()', 'cron-key of admin-JWT'],
        'GET /api/v1/jobs/failed' => ['JobWorkerController@failed', 'authorize()', 'cron-key of admin-JWT'],
        'POST /api/v1/jobs/retry/{id}' => ['JobWorkerController@retry', 'authorize()', 'cron-key of admin-JWT'],
        'DELETE /api/v1/jobs/purge' => ['JobWorkerController@purge', 'authorize()', 'cron-key of admin-JWT'],
        // Webhooks: HMAC-handtekening (fail-closed zonder secret).
        'POST /api/v1/webhooks/supplier/{supplierId}' => [
            'WebhookController@handleSupplierWebhook',
            'validateWebhookSignature',
            'HMAC-SHA256 handtekening',
        ],
        // Publiek anoniem, expliciete allowlist met reden:
        'GET /api/v1/public/booking/slots' => [
            'BookingController@slots',
            'RateLimiter::check',
            'anoniem: vrije slots tonen, rate-limited, geen PII',
        ],
        'POST /api/v1/public/booking' => [
            'BookingController@create',
            'RateLimiter::check',
            'anoniem: online boeken, rate-limited per IP en e-mail',
        ],
        'GET /api/v1/public/payment/{token}' => [
            'PublicPaymentController@show',
            'RateLimiter::check',
            'anoniem met betaaltoken, rate-limited, minimale info',
        ],
        'POST /api/v1/public/payment' => [
            'PublicPaymentController@show',
            'RateLimiter::check',
            'anoniem met betaaltoken in body, rate-limited',
        ],
    ];

    private const PUBLIC_PREFIXES = [
        '/api/v1/public/',
        '/api/v1/automation/',
        '/api/v1/jobs/',
        '/api/v1/webhooks/',
    ];

    /** @return array<string, string> "METHOD /template" => handler */
    private function discoveredPublicRoutes(): array
    {
        $root = dirname(__DIR__, 2);
        $routes = [];
        foreach (glob($root . '/routes/*.php') ?: [] as $file) {
            $source = (string) file_get_contents($file);
            preg_match_all(
                '/\$router->(get|post|put|patch|delete)\(\s*\'([^\']+)\'\s*,\s*\'([^\']+)\'/',
                $source,
                $matches,
                PREG_SET_ORDER
            );
            foreach ($matches as $match) {
                foreach (self::PUBLIC_PREFIXES as $prefix) {
                    if (str_starts_with($match[2], $prefix)) {
                        $routes[strtoupper($match[1]) . ' ' . $match[2]] = $match[3];
                    }
                }
            }
        }
        ksort($routes);
        return $routes;
    }

    private function methodBody(string $controller, string $method): string
    {
        $file = dirname(__DIR__, 2) . '/src/Controllers/' . $controller . '.php';
        $source = (string) file_get_contents($file);
        $pattern = '/function ' . preg_quote($method, '/') . '\s*\(.*?\n    \}/s';
        self::assertMatchesRegularExpression($pattern, $source, "{$controller}@{$method} niet gevonden");
        preg_match($pattern, $source, $m);
        return $m[0];
    }

    public function testElkePubliekePrefixRouteIsGeclassificeerd(): void
    {
        $discovered = $this->discoveredPublicRoutes();
        $classified = self::CLASSIFICATION;
        ksort($classified);
        self::assertSame(
            array_keys($classified),
            array_keys($discovered),
            'Nieuwe/verdwenen route onder public/automation/jobs/webhooks: '
            . 'classificeer ze in PublicSurfaceHardeningTest (auth-mechanisme '
            . 'of anonieme allowlist met reden) voordat ze live gaat'
        );
        foreach ($discovered as $route => $handler) {
            self::assertSame(
                self::CLASSIFICATION[$route][0],
                $handler,
                "{$route} wijst naar een andere handler dan geclassificeerd"
            );
        }
    }

    public function testElkePubliekeHandlerAuthenticeertZelf(): void
    {
        foreach (self::CLASSIFICATION as $route => [$handler, $marker, $reason]) {
            [$controller, $method] = explode('@', $handler);
            $body = $this->methodBody($controller, $method);
            self::assertStringContainsString(
                $marker,
                $body,
                "{$route} ({$reason}): handler roept {$marker} niet aan"
            );
        }
        // De gedelegeerde helpers moeten echt op cron-key/admin
        // controleren, niet alleen bestaan.
        $controller = (string) file_get_contents(
            dirname(__DIR__, 2) . '/src/Core/Controller.php'
        );
        self::assertStringContainsString('function verifyCronOrAdmin', $controller);
        self::assertStringContainsString('hash_equals($expectedKey, $cronKey)', $controller);
        // Router slaat auth alleen over voor exact deze prefixes.
        $router = (string) file_get_contents(dirname(__DIR__, 2) . '/src/Core/Router.php');
        foreach (self::PUBLIC_PREFIXES as $prefix) {
            self::assertStringContainsString("'" . $prefix . "'", $router, $prefix);
        }
    }

    public function testCorsEenImplementatieMetCronKey(): void
    {
        $allowed = ['https://garage.example.com'];
        $headers = SecurityHelper::corsHeaders('https://garage.example.com', $allowed);
        self::assertSame('https://garage.example.com', $headers['Access-Control-Allow-Origin'] ?? null);
        self::assertStringContainsString(
            'X-Cron-Key',
            $headers['Access-Control-Allow-Headers'] ?? ''
        );
        self::assertSame('true', $headers['Access-Control-Allow-Credentials'] ?? null);
        self::assertSame('Origin', $headers['Vary'] ?? null);

        // Niet-toegestane origin: geen Allow-Origin, wel Vary.
        $denied = SecurityHelper::corsHeaders('https://evil.example.com', $allowed);
        self::assertArrayNotHasKey('Access-Control-Allow-Origin', $denied);
        self::assertSame('Origin', $denied['Vary'] ?? null);
        // Geen Origin-header: geen CORS-headers.
        self::assertSame([], SecurityHelper::corsHeaders('', $allowed));
        self::assertSame([], SecurityHelper::corsHeaders(null, $allowed));

        // Drift-guard: index.php en Response.php gebruiken allebei
        // de centrale implementatie en zetten zelf geen
        // Access-Control-headers meer.
        $root = dirname(__DIR__, 2);
        foreach (['public/index.php', 'src/Core/Response.php'] as $file) {
            $source = (string) file_get_contents($root . '/' . $file);
            self::assertStringContainsString('corsHeaders(', $source, $file);
            self::assertStringNotContainsString('Access-Control-Allow', $source, $file);
        }
    }

    public function testLegacyImportFeatureFlagMatrix(): void
    {
        // Default: uit in productie/demo/onbekend, aan in dev/testing.
        self::assertFalse(ImportLegacyController::enabled(['APP_ENV' => 'production']));
        self::assertFalse(ImportLegacyController::enabled(
            ['APP_ENV' => 'production', 'DEMO_MODE' => 'true']
        ));
        self::assertFalse(ImportLegacyController::enabled(['APP_ENV' => 'staging']));
        self::assertFalse(ImportLegacyController::enabled([]));
        self::assertTrue(ImportLegacyController::enabled(['APP_ENV' => 'development']));
        self::assertTrue(ImportLegacyController::enabled(['APP_ENV' => 'testing']));
        // Expliciet wint altijd.
        self::assertTrue(ImportLegacyController::enabled(
            ['APP_ENV' => 'production', 'LEGACY_IMPORT_ENABLED' => 'true']
        ));
        self::assertFalse(ImportLegacyController::enabled(
            ['APP_ENV' => 'development', 'LEGACY_IMPORT_ENABLED' => 'false']
        ));
        self::assertFalse(ImportLegacyController::enabled(
            ['APP_ENV' => 'development', 'LEGACY_IMPORT_ENABLED' => '0']
        ));
    }

    public function testLegacyImportFlagUitGeeft403(): void
    {
        $savedEnv = getenv('LEGACY_IMPORT_ENABLED');
        $savedServer = $_ENV['LEGACY_IMPORT_ENABLED'] ?? null;
        $savedAppEnv = getenv('APP_ENV');
        $savedAppServer = $_ENV['APP_ENV'] ?? null;
        // Config-singleton eerst in testing-omgeving opbouwen;
        // daarna leest Config::env() de productie-env voor de flag.
        \GaragePro\Config\Config::getInstance();
        try {
            putenv('APP_ENV=production');
            $_ENV['APP_ENV'] = 'production';
            putenv('LEGACY_IMPORT_ENABLED');
            unset($_ENV['LEGACY_IMPORT_ENABLED']);
            $_SERVER['REQUEST_METHOD'] = 'POST';
            $_SERVER['REQUEST_URI'] = '/api/v1/import/legacy-invoices';
            $response = (new ImportLegacyController(new Request()))->legacyInvoices();
            self::assertSame(403, $response->getStatusCode());
            self::assertStringContainsString(
                'FEATURE_DISABLED',
                (string) json_encode($response->getData())
            );
        } finally {
            $savedEnv === false ? putenv('LEGACY_IMPORT_ENABLED')
                : putenv('LEGACY_IMPORT_ENABLED=' . $savedEnv);
            $savedAppEnv === false ? putenv('APP_ENV') : putenv('APP_ENV=' . $savedAppEnv);
            if ($savedServer === null) {
                unset($_ENV['LEGACY_IMPORT_ENABLED']);
            } else {
                $_ENV['LEGACY_IMPORT_ENABLED'] = $savedServer;
            }
            if ($savedAppServer === null) {
                unset($_ENV['APP_ENV']);
            } else {
                $_ENV['APP_ENV'] = $savedAppServer;
            }
        }
    }
}
