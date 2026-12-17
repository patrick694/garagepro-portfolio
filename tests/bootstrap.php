<?php

declare(strict_types=1);

// Definieer test-omgeving env vars zodat Config.php geen DB of .jwt_secret nodig heeft
$_ENV['APP_ENV']     = 'testing';
$_ENV['JWT_SECRET']  = 'test-secret-key-for-phpunit-only-not-production';
$_ENV['DB_HOST']     = 'localhost';
$_ENV['DB_NAME']     = 'garagepro_test';
$_ENV['DB_USER']     = 'garagepro_user';
$_ENV['DB_PASSWORD'] = '';
$_ENV['LOGGING_PATH'] = sys_get_temp_dir();

// Load autoloader
require_once dirname(__DIR__) . '/vendor/autoload.php';

// Register GaragePro namespace
spl_autoload_register(function (string $class): void {
    $prefix = 'GaragePro\\';
    if (!str_starts_with($class, $prefix)) {
        return;
    }
    $rel  = substr($class, strlen($prefix));
    $file = dirname(__DIR__) . '/src/' . str_replace('\\', '/', $rel) . '.php';
    if (file_exists($file)) {
        require_once $file;
    }
});
