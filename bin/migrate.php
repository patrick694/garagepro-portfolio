#!/usr/bin/env php
<?php

declare(strict_types=1);

/**
 * CLI Migration Runner
 *
 * Usage:
 *   php bin/migrate.php              — Run pending migrations
 *   php bin/migrate.php status       — Show migration status
 *   php bin/migrate.php mark-applied — Mark all existing migrations as applied
 */

// Load environment
$envFile = dirname(__DIR__) . '/.env';
if (file_exists($envFile)) {
    $lines = file($envFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    foreach ($lines as $line) {
        if (strpos($line, '=') !== false && strpos($line, '#') !== 0) {
            [$key, $value] = explode('=', $line, 2);
            $_ENV[trim($key)] = trim($value);
        }
    }
}

// Autoload
require_once dirname(__DIR__) . '/vendor/autoload.php';

spl_autoload_register(function ($class) {
    $prefix = 'GaragePro\\';
    if (strpos($class, $prefix) !== 0) return;
    $relativeClass = substr($class, strlen($prefix));
    $file = dirname(__DIR__) . '/src/' . str_replace('\\', '/', $relativeClass) . '.php';
    if (file_exists($file)) require $file;
});

// ── Run ──
$command = $argv[1] ?? 'run';
$runner = new \GaragePro\Core\MigrationRunner();

switch ($command) {
    case 'status':
        echo "Migration Status\n";
        echo str_repeat('─', 60) . "\n";
        $status = $runner->status();
        foreach ($status['applied'] as $row) {
            printf("✅  %-45s  %s\n", $row['filename'], $row['applied_at']);
        }
        foreach ($status['pending'] as $name) {
            printf("⬜  %-45s  pending\n", $name);
        }
        echo str_repeat('─', 60) . "\n";
        printf("Applied: %d | Pending: %d\n", count($status['applied']), count($status['pending']));
        break;

    case 'mark-applied':
        echo "Marking all existing migration files as applied...\n";
        $dir = dirname(__DIR__) . '/database';
        $files = glob($dir . '/migration_*.sql');
        sort($files);
        $count = 0;
        foreach ($files as $file) {
            $filename = basename($file);
            $runner->markApplied($filename, $file);
            echo "  ✅ {$filename}\n";
            $count++;
        }
        echo "\nMarked {$count} migrations as applied.\n";
        break;

    case 'run':
    default:
        echo "Running pending migrations...\n";
        $results = $runner->runPending();
        if (empty($results)) {
            echo "No pending migrations.\n";
        } else {
            foreach ($results as $r) {
                $icon = $r['success'] ? '✅' : '❌';
                echo "  {$icon} {$r['filename']}";
                if (isset($r['time_ms'])) echo " ({$r['time_ms']}ms)";
                if (!$r['success']) echo " — {$r['error']}";
                echo "\n";
            }
        }
        break;
}
