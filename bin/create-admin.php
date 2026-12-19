#!/usr/bin/env php
<?php

/**
 * Maak de eerste admin aan op een seed-vrije installatie (GP-001).
 *
 * Productie (docker-compose.prod.yml) seedt geen demo-admin meer;
 * dit is de enige manier om de eerste admin te krijgen. Werkt
 * alleen zolang er nog geen enkele user bestaat. Het wachtwoord
 * is tijdelijk: must_change_password=1 dwingt bij de eerste login
 * in echte productie een wachtwoordwijziging af.
 *
 * Usage (in de app-container):
 *   docker compose --env-file .env.prod -f docker-compose.prod.yml \
 *     -p garagepro-prod exec app \
 *     php bin/create-admin.php admin@voorbeeld.be "Naam"
 * Het wachtwoord wordt interactief gevraagd, of gelezen uit
 * GP_ADMIN_PASSWORD als die gezet is (scripting/tests; let op
 * shell-history — interactief heeft de voorkeur).
 */

declare(strict_types=1);

// Load environment (zelfde patroon als bin/migrate.php; container-
// env wint via Config::env()).
$envFile = dirname(__DIR__) . '/.env';
if (file_exists($envFile)) {
    $lines = file($envFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [];
    foreach ($lines as $line) {
        if (strpos($line, '=') !== false && strpos($line, '#') !== 0) {
            [$key, $value] = explode('=', $line, 2);
            $_ENV[trim($key)] = trim($value);
        }
    }
}

require_once dirname(__DIR__) . '/vendor/autoload.php';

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

use GaragePro\Config\BootGuard;
use GaragePro\Config\Config;
use GaragePro\Core\FirstAdminCreator;

$email = trim((string) ($argv[1] ?? ''));
$name = trim((string) ($argv[2] ?? ''));
if ($email === '' || $name === '') {
    fwrite(STDERR, "Gebruik: php bin/create-admin.php <e-mail> <naam>\n");
    exit(2);
}

if (BootGuard::isDemoMode(Config::env())) {
    fwrite(STDERR, "DEMO_MODE staat aan: de demo gebruikt de geseede demo-login, geen create-admin.\n");
    exit(2);
}

$password = getenv('GP_ADMIN_PASSWORD');
if ($password === false || $password === '') {
    fwrite(STDOUT, 'Tijdelijk wachtwoord (min. 12 tekens, wordt bij eerste login gewijzigd): ');
    $password = rtrim((string) fgets(STDIN), "\r\n");
    fwrite(STDOUT, 'Herhaal wachtwoord: ');
    $repeat = rtrim((string) fgets(STDIN), "\r\n");
    if ($password !== $repeat) {
        fwrite(STDERR, "Wachtwoorden komen niet overeen.\n");
        exit(2);
    }
}

try {
    $id = FirstAdminCreator::create($email, $name, $password);
} catch (\Throwable $e) {
    fwrite(STDERR, 'Mislukt: ' . $e->getMessage() . "\n");
    exit(1);
}

echo "Admin aangemaakt (id {$id}, {$email}). "
    . "Log in met het tijdelijke wachtwoord en wijzig het meteen "
    . "(must-change wordt afgedwongen in productie).\n";
