<?php

declare(strict_types=1);

// Load environment
$envFile = dirname(__DIR__) . '/.env';
if (file_exists($envFile)) {
    $lines = file($envFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [];
    foreach ($lines as $line) {
        if (strpos($line, '=') !== false && strpos($line, '#') !== 0) {
            list($key, $value) = explode('=', $line, 2);
            $_ENV[trim($key)] = trim($value);
        }
    }
}

// Error reporting — NOOIT errors tonen in productie
error_reporting(E_ALL);
$bootstrapDebug = ($_ENV['APP_DEBUG'] ?? 'false') === 'true';
// Fail-closed (GP-054), zelfde whitelist als BootGuard: alleen
// development/testing is geen productie; een typefout of ontbrekende
// APP_ENV mag display_errors nooit aanzetten. Container-env wint van
// het .env-bestand, net als in Config::env().
$bootstrapEnv = getenv('APP_ENV');
if ($bootstrapEnv === false) {
    $bootstrapEnv = $_ENV['APP_ENV'] ?? '';
}
$bootstrapProduction = !in_array(
    strtolower(trim((string) $bootstrapEnv)),
    ['development', 'testing'],
    true
);
ini_set('display_errors', ($bootstrapDebug && !$bootstrapProduction) ? '1' : '0');

// Timezone: APP_TIMEZONE uit de omgeving, gevalideerd tegen de
// bekende zones (een typefout mag de app niet breken).
$bootstrapTz = getenv('APP_TIMEZONE') ?: ($_ENV['APP_TIMEZONE'] ?? 'Europe/Brussels');
date_default_timezone_set(
    in_array($bootstrapTz, timezone_identifiers_list(), true)
        ? $bootstrapTz
        : 'Europe/Brussels'
);

// Autoload
require_once dirname(__DIR__) . '/vendor/autoload.php';

// PSR-4 Autoloading for GaragePro
spl_autoload_register(function ($class) {
    $prefix = 'GaragePro\\';
    if (strpos($class, $prefix) !== 0) {
        return;
    }

    $relativeClass = substr($class, strlen($prefix));
    $file = dirname(__DIR__) . '/src/' . str_replace('\\', '/', $relativeClass) . '.php';

    if (file_exists($file)) {
        require $file;
    }
});

// CORS Headers — alleen toegestane origins (beveiliging)
$origin = $_SERVER['HTTP_ORIGIN'] ?? '';
try {
    $config = \GaragePro\Config\Config::getInstance();
} catch (\Throwable $e) {
    // Boot-guard (demo-secrets in productie) of andere config-fout:
    // fail closed met JSON, geen witte pagina / stacktrace.
    error_log('[boot] ' . $e->getMessage());
    http_response_code(500);
    header('Content-Type: application/json');
    echo json_encode([
        'success' => false,
        'error' => ['code' => 'BOOT_ERROR', 'message' => 'Serverconfiguratie ongeldig'],
    ]);
    exit;
}
$isDebug = $config->isDebug();
$isProduction = $config->isProduction();
ini_set('display_errors', ($isDebug && !$isProduction) ? '1' : '0');

// Security headers op alle API-responses, ook de OPTIONS-preflight
// hieronder (Apache zet ze alleen nog voor niet-API-paden, zie
// docker/000-default.conf, zodat ze niet dubbel staan).
foreach (\GaragePro\Utils\SecurityHelper::getSecurityHeaders() as $name => $value) {
    header("{$name}: {$value}");
}

$allowedOrigins = $config->get('cors.allowed_origins', []);
if ($origin && in_array($origin, $allowedOrigins, true)) {
    header("Access-Control-Allow-Origin: {$origin}");
    header("Access-Control-Allow-Methods: GET, POST, PUT, PATCH, DELETE, OPTIONS");
    header("Access-Control-Allow-Headers: Content-Type, Authorization, X-Request-ID, X-Cron-Key");
    header("Access-Control-Allow-Credentials: true");
    header("Access-Control-Max-Age: 86400");
}

// Handle OPTIONS
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

// Initialize application
try {
    // Generate and store request ID for tracing
    $requestId = \GaragePro\Utils\SecurityHelper::generateRequestId();
    $_SERVER['REQUEST_ID'] = $requestId;

    // Request & Response
    $request = new \GaragePro\Core\Request();
    $response = new \GaragePro\Core\Response();

    // Add request ID to response header
    $response->setHeader('X-Request-ID', $requestId);

    // Router
    $router = new \GaragePro\Core\Router();

    // Setup routes
    setupRoutes($router);

    // Dispatch
    $response = $router->dispatch($request);

    // Preserve request ID header on the final response
    $response->setHeader('X-Request-ID', $requestId);

    // Send response
    $response->send();
} catch (\Throwable $e) {
    error_log('[fatal] ' . $e->getMessage());
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'error' => [
            'code' => 'INTERNAL_ERROR',
            'message' => 'An error occurred',
            'request_id' => $_SERVER['REQUEST_ID'] ?? null,
        ],
    ]);
}

/**
 * Setup application routes
 *
 * Routes zijn gesplitst per module in de /routes/ directory.
 * Voeg een nieuwe module toe door een nieuw bestand aan te maken en hier te requiren.
 */
function setupRoutes(\GaragePro\Core\Router $router): void
{
    $dir = dirname(__DIR__) . '/routes';

    require $dir . '/auth.php';         // Auth + universele zoekfunctie
    require $dir . '/suppliers.php';    // Leveranciers, bestellingen, webhooks
    require $dir . '/customers.php';    // Klanten + GDPR
    require $dir . '/vehicles.php';     // Voertuigen + leenwagens
    require $dir . '/workorders.php';   // Werkbonnen, regels, herzieningsverzoeken
    require $dir . '/invoices.php';     // Facturen + factuurregels
    require $dir . '/stock.php';        // Magazijn / onderdelen
    require $dir . '/employees.php';    // Medewerkers, uren, planning
    require $dir . '/fleet.php';        // Vloot, autohotel, contracten, kasboek, garageregister
    require $dir . '/users.php';        // Gebruikersbeheer + backup
    require $dir . '/integrations.php'; // Google, Email, Notificaties, Peppol, Car-Pass, Sepay
    require $dir . '/coda.php';         // CODA bank-import + transactie-vereffening
    require $dir . '/automation.php';   // Geplande taken + handmatige triggers
    require $dir . '/reports.php';        // Financiële en operationele rapportages
    require $dir . '/import.php';        // Factuur import (PDF/XML/LEGACY Excel)
    require $dir . '/migrations.php';   // Database migration runner
    require $dir . '/status.php';       // Workflow-statussen + autocomplete
    require $dir . '/portal.php';       // Klantenportaal
}
