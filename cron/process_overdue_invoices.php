<?php

/**
 * cron/process_overdue_invoices.php
 *
 * Automatische verwerking van vervallen facturen.
 * Draait elke nacht via cron-reminders.sh.
 *
 * Wat dit script doet:
 *  1. Haal alle facturen op met status 'verstuurd' en een vervaldatum in het verleden.
 *  2. Zet de status van elke factuur op 'vervallen' in de database.
 *  3. Stuur de klant automatisch een betalingsherinnering via Gmail.
 *  4. Log elke actie via InvoiceAuditLogger.
 *
 * Gebruik:
 *   php /var/www/garagepro/cron/process_overdue_invoices.php
 *
 * Cron (elke nacht om 02:00):
 *   0 2 * * * www-data php /var/www/garagepro/cron/process_overdue_invoices.php >> /var/www/garagepro/logs/cron_overdue.log 2>&1
 */

declare(strict_types=1);

// ── Bootstrap ─────────────────────────────────────────────────────────────────

define('GARAGEPRO_ROOT', dirname(__DIR__));

require_once GARAGEPRO_ROOT . '/vendor/autoload.php';

// Lockout: nooit twee instanties tegelijk (dubbele mails/boekingen).
$lockHandle = fopen(sys_get_temp_dir() . '/garagepro-process_overdue_invoices.php.lock', 'c');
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

use GaragePro\Services\Invoice\InvoiceDataProvider;
use GaragePro\Services\InvoiceEmailService;

// Demo: cron-acties (mail/automatisering) draaien nooit in DEMO_MODE.
if (\GaragePro\Config\DemoMode::enabled()) {
    echo '[cron] DEMO_MODE: overgeslagen' . PHP_EOL;
    exit(0);
}

// ── Logging helper ────────────────────────────────────────────────────────────

$logLine = function (string $level, string $message, array $context = []): void {
    $ts   = date('Y-m-d H:i:s');
    $ctx  = $context ? ' ' . json_encode($context, JSON_UNESCAPED_UNICODE) : '';
    $line = "[{$ts}] [{$level}] {$message}{$ctx}";
    echo $line . PHP_EOL;
    file_put_contents(GARAGEPRO_ROOT . '/logs/cron_overdue.log', $line . PHP_EOL, FILE_APPEND);
};

// ── Main ──────────────────────────────────────────────────────────────────────

$logLine('INFO', 'Overdue invoice cron gestart');

$stats = [
    'processed' => 0,
    'overdue'   => 0,
    'reminded'  => 0,
    'skipped'   => 0,
    'errors'    => 0,
];

try {
    $dataProvider = new InvoiceDataProvider();
    $emailService = new InvoiceEmailService(gmailUserId: 2);

    $overdueInvoices = $dataProvider->getOverdueInvoices();

    if (empty($overdueInvoices)) {
        $logLine('INFO', 'Geen vervallen facturen gevonden');
    } else {
        $logLine('INFO', count($overdueInvoices) . ' vervallen factuur/facturen gevonden');
    }

    foreach ($overdueInvoices as $invoice) {
        $invoiceId  = (int) $invoice['id'];
        $docNumber  = $invoice['invoice_number'] ?? "#{$invoiceId}";
        $dueDate    = $invoice['due_date']        ?? '?';
        $klantEmail = $invoice['customer_email']  ?? null;

        $stats['processed']++;

        // ── Stap 1: Zet status naar 'vervallen' ───────────────────────────────
        $dataProvider->markAsOverdue($invoiceId);
        $stats['overdue']++;

        $logLine('INFO', "Factuur {$docNumber} ({$invoiceId}) gemarkeerd als vervallen", [
            'due_date' => $dueDate,
            'customer' => $klantEmail,
        ]);

        // ── Stap 2: Verstuur betalingsherinnering ─────────────────────────────
        if (!$klantEmail) {
            $logLine('WARN', "Factuur {$docNumber}: geen emailadres - herinnering overgeslagen");
            $stats['skipped']++;
            continue;
        }

        $result = $emailService->sendReminder($invoiceId);

        if ($result['success']) {
            $stats['reminded']++;
            $logLine('INFO', "Herinnering verstuurd voor factuur {$docNumber}", [
                'to'      => $klantEmail,
                'invoice' => $docNumber,
            ]);
        } else {
            $stats['errors']++;
            $logLine('ERROR', "Herinnering mislukt voor factuur {$docNumber}", [
                'to'    => $klantEmail,
                'error' => $result['error'] ?? 'Onbekende fout',
            ]);
        }
    }
} catch (\Throwable $e) {
    $logLine('CRITICAL', 'Onverwachte fout in overdue cron', [
        'error' => $e->getMessage(),
        'file'  => $e->getFile() . ':' . $e->getLine(),
    ]);
    exit(1);
}

// ── Samenvatting ──────────────────────────────────────────────────────────────

$logLine('INFO', 'Overdue invoice cron klaar', $stats);
echo PHP_EOL . '=== SAMENVATTING ===' . PHP_EOL;
echo "  Verwerkt    : {$stats['processed']}" . PHP_EOL;
echo "  Vervallen   : {$stats['overdue']}"   . PHP_EOL;
echo "  Herinnerd   : {$stats['reminded']}"  . PHP_EOL;
echo "  Overgeslagen: {$stats['skipped']}"   . PHP_EOL;
echo "  Fouten      : {$stats['errors']}"    . PHP_EOL;
echo PHP_EOL;

exit($stats['errors'] > 0 ? 1 : 0);
