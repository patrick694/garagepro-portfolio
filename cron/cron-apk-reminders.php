<?php

/**
 * cron/cron-apk-reminders.php
 *
 * Automatische APK/keuringsherinneringen per e-mail.
 * Draait elke ochtend via cron-reminders.sh.
 *
 * Wat dit script doet:
 *  1. Haalt alle voertuigen op waarvan de keuring binnen 30 dagen vervalt.
 *  2. Slaat over als er al een herinnering verstuurd werd voor deze datum.
 *  3. Slaat over als er al een actieve werkorder bestaat voor dit voertuig.
 *  4. Stuurt een gepersonaliseerde keuringsherinnering via Gmail.
 *  5. Logt elke actie in notifications_log.
 *
 * Gebruik:
 *   php /var/www/garagepro/cron/cron-apk-reminders.php
 *
 * Cron (elke ochtend om 08:00):
 *   0 8 * * * www-data php /var/www/garagepro/cron/cron-apk-reminders.php >> /var/www/garagepro/logs/cron_apk.log 2>&1
 */

declare(strict_types=1);

// ── Bootstrap ─────────────────────────────────────────────────────────────────

define('GARAGEPRO_ROOT', dirname(__DIR__));

require_once GARAGEPRO_ROOT . '/vendor/autoload.php';

// Lockout: nooit twee instanties tegelijk (dubbele mails/boekingen).
$lockHandle = fopen(sys_get_temp_dir() . '/garagepro-cron-apk-reminders.php.lock', 'c');
if ($lockHandle === false || !flock($lockHandle, LOCK_EX | LOCK_NB)) {
    echo '[cron] al actief, overgeslagen' . PHP_EOL;
    exit(0);
}

// Laad .env als die bestaat
$envFile = GARAGEPRO_ROOT . '/.env';
if (file_exists($envFile)) {
    $lines = file($envFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [];
    foreach ($lines as $line) {
        if (str_starts_with(trim($line), '#')) {
            continue;
        }
        [$key, $value] = array_map('trim', explode('=', $line, 2) + ['', '']);
        if ($key !== '' && !array_key_exists($key, $_ENV)) {
            $_ENV[$key] = $value;
            putenv("{$key}={$value}");
        }
    }
}

use GaragePro\Services\KeuringReminderService;

// Demo: cron-acties (mail/automatisering) draaien nooit in DEMO_MODE.
if (\GaragePro\Config\DemoMode::enabled()) {
    echo '[cron] DEMO_MODE: overgeslagen' . PHP_EOL;
    exit(0);
}

// ── Logging helper ────────────────────────────────────────────────────────────

$logFile = GARAGEPRO_ROOT . '/logs/cron_apk.log';

$logLine = function (string $level, string $message, array $context = []) use ($logFile): void {
    $ts   = date('Y-m-d H:i:s');
    $ctx  = $context ? ' ' . json_encode($context, JSON_UNESCAPED_UNICODE) : '';
    $line = "[{$ts}] [{$level}] {$message}{$ctx}";
    echo $line . PHP_EOL;
    file_put_contents($logFile, $line . PHP_EOL, FILE_APPEND);
};

// ── Main ──────────────────────────────────────────────────────────────────────

$logLine('INFO', 'APK/keuring reminder cron gestart');

try {
    // Gmail-gebruikers-ID 2 = het garageaccount (zie company_settings / users tabel)
    $service = new KeuringReminderService(gmailUserId: 2);
    $stats   = $service->processReminders();
} catch (\Throwable $e) {
    $logLine('CRITICAL', 'Onverwachte fout in APK-reminder cron', [
        'error' => $e->getMessage(),
        'file'  => $e->getFile() . ':' . $e->getLine(),
    ]);
    exit(1);
}

// ── Samenvatting ──────────────────────────────────────────────────────────────

$logLine('INFO', 'APK/keuring reminder cron klaar', [
    'sent'    => $stats['sent'],
    'skipped' => $stats['skipped'],
    'errors'  => $stats['errors'],
]);

echo PHP_EOL . '=== SAMENVATTING ===' . PHP_EOL;
echo "  Verstuurd   : {$stats['sent']}"    . PHP_EOL;
echo "  Overgeslagen: {$stats['skipped']}" . PHP_EOL;
echo "  Fouten      : {$stats['errors']}"  . PHP_EOL;

if (!empty($stats['details'])) {
    echo PHP_EOL . '=== VERSTUURD ===' . PHP_EOL;
    foreach ($stats['details'] as $d) {
        echo "  [{$d['vehicle']}] → {$d['to']} (keuring: {$d['keuring_datum']}, nog {$d['days_until']} dagen)" . PHP_EOL;
    }
}

echo PHP_EOL;

exit($stats['errors'] > 0 ? 1 : 0);
