<?php

declare(strict_types=1);

namespace GaragePro\Controllers;

use GaragePro\Core\Controller;
use GaragePro\Core\Response;
use GaragePro\Services\AutomationService;
use GaragePro\Services\KeuringReminderService;
use GaragePro\Utils\RateLimiter;

/**
 * AutomationController — Geautomatiseerde taken via cron of handmatig door admin
 *
 * Alle endpoints zijn beveiligd via cron secret OF admin auth token.
 *
 * POST /api/v1/automation/keuring-reminders — APK/keuringsherinneringen per email
 * POST /api/v1/automation/overdue-invoices  — Vervallen facturen markeren + herinnering
 * POST /api/v1/automation/contract-expiry   — Contracten verloop + waarschuwing
 * POST /api/v1/automation/low-stock         — Lage voorraad alert
 * POST /api/v1/automation/backup            — Database backup
 * POST /api/v1/automation/cleanup           — Log opschoning
 * GET  /api/v1/automation/status            — Status overzicht van alle taken
 */
class AutomationController extends Controller
{
    private AutomationService $automation;
    private KeuringReminderService $keuringService;

    public function __construct(?\GaragePro\Core\Request $request = null)
    {
        parent::__construct($request);
        $this->automation     = new AutomationService();
        $this->keuringService = new KeuringReminderService();
    }

    /**
     * POST /api/v1/automation/run-all
     *
     * Run all daily automation tasks in one call (used by cron),
     * inclusief de dagelijkse database-backup (in DEMO_MODE:
     * eerlijk geskipt met reden, geen fout).
     */
    public function runAll(): Response
    {
        if (!$this->verifyCronOrAuth()) {
            return $this->forbidden('Geen toegang');
        }

        $results = [];
        $totalErrors = 0;

        // 1. APK/keuring reminders
        try {
            $results['keuring_reminders'] = $this->keuringService->processReminders();
            $totalErrors += $results['keuring_reminders']['errors'];
        } catch (\Exception $e) {
            $this->logger->error('runAll: keuring reminders failed', ['error' => $e->getMessage()]);
            $results['keuring_reminders'] = ['error' => 'Interne fout'];
            $totalErrors++;
        }

        // 2. Overdue invoices
        try {
            $results['overdue_invoices'] = $this->automation->processOverdueInvoices();
            $totalErrors += $results['overdue_invoices']['errors'];
        } catch (\Exception $e) {
            $this->logger->error('runAll: overdue invoices failed', ['error' => $e->getMessage()]);
            $results['overdue_invoices'] = ['error' => 'Interne fout'];
            $totalErrors++;
        }

        // 3. Contract expiry
        try {
            $results['contract_expiry'] = $this->automation->processContractExpiry();
            $totalErrors += $results['contract_expiry']['errors'];
        } catch (\Exception $e) {
            $this->logger->error('runAll: contract expiry failed', ['error' => $e->getMessage()]);
            $results['contract_expiry'] = ['error' => 'Interne fout'];
            $totalErrors++;
        }

        // 4. Low stock alerts
        try {
            $results['low_stock'] = $this->automation->processLowStockAlerts();
        } catch (\Exception $e) {
            $this->logger->error('runAll: low stock failed', ['error' => $e->getMessage()]);
            $results['low_stock'] = ['error' => 'Interne fout'];
            $totalErrors++;
        }

        // 5. Database backup (dagelijks, zie docs/SECURITY.md).
        // In DEMO_MODE eerlijk skippen: backup is daar geblokkeerd
        // (DemoMode-guard) en de demo-reset maakt hem zinloos; een
        // skip is geen fout en telt niet mee in total_errors.
        if (\GaragePro\Config\DemoMode::enabled()) {
            $results['backup'] = [
                'success' => false,
                'skipped' => true,
                'reason' => 'DEMO_MODE: backup uitgeschakeld in de demo',
                'errors' => 0,
            ];
        } else {
            try {
                $backup = $this->automation->processBackup();
                $results['backup'] = [
                    'success' => (bool) ($backup['success'] ?? false),
                    'skipped' => false,
                    'filename' => $backup['filename'] ?? '',
                    'size' => (int) ($backup['size'] ?? 0),
                    'cleaned' => (int) ($backup['cleaned'] ?? 0),
                    'errors' => (int) ($backup['errors'] ?? 0),
                ];
                if (!$results['backup']['success'] || $results['backup']['errors'] > 0) {
                    $totalErrors += max(1, $results['backup']['errors']);
                }
            } catch (\Exception $e) {
                $this->logger->error('runAll: backup failed', ['error' => $e->getMessage()]);
                $results['backup'] = ['success' => false, 'skipped' => false, 'error' => 'Interne fout', 'errors' => 1];
                $totalErrors++;
            }
        }

        // 6. Log cleanup
        try {
            $results['cleanup'] = $this->automation->processCleanup();
        } catch (\Exception $e) {
            $this->logger->error('runAll: cleanup failed', ['error' => $e->getMessage()]);
            $results['cleanup'] = ['error' => 'Interne fout'];
            $totalErrors++;
        }

        return $this->success([
            'message' => "Dagelijkse automatisering voltooid" . ($totalErrors > 0 ? " ({$totalErrors} fouten)" : ""),
            'executed_at' => date('Y-m-d H:i:s'),
            'total_errors' => $totalErrors,
            'tasks' => $results,
        ]);
    }

    /**
     * POST /api/v1/automation/keuring-reminders
     *
     * Stuurt APK/keuringsherinneringen naar klanten waarvan de keuring
     * binnen 30 dagen vervalt. Slaat over als er al een actieve werkorder bestaat.
     */
    public function keuringReminders(): Response
    {
        if (!$this->verifyCronOrAuth()) {
            return $this->forbidden('Geen toegang');
        }

        try {
            $stats = $this->keuringService->processReminders();
            return $this->success([
                'message'  => "Keuringsherinneringen: {$stats['sent']} verstuurd, {$stats['skipped']} overgeslagen, {$stats['errors']} fouten",
                'sent'     => $stats['sent'],
                'skipped'  => $stats['skipped'],
                'errors'   => $stats['errors'],
                'details'  => $stats['details'],
            ]);
        } catch (\Exception $e) {
            return $this->handleInternalError('Keuringsherinneringen mislukt', $e);
        }
    }

    /**
     * POST /api/v1/automation/overdue-invoices
     */
    public function overdueInvoices(): Response
    {
        if (!$this->verifyCronOrAuth()) {
            return $this->forbidden('Geen toegang');
        }

        try {
            $stats = $this->automation->processOverdueInvoices();
            return $this->success([
                'message' => "Vervallen facturen: {$stats['marked']} gemarkeerd, {$stats['reminders_sent']} herinneringen verstuurd, {$stats['errors']} fouten",
                'marked' => $stats['marked'],
                'reminders_sent' => $stats['reminders_sent'],
                'errors' => $stats['errors'],
                'details' => $stats['details'],
            ]);
        } catch (\Exception $e) {
            return $this->handleInternalError('Vervallen facturen verwerken mislukt', $e);
        }
    }

    /**
     * POST /api/v1/automation/contract-expiry
     */
    public function contractExpiry(): Response
    {
        if (!$this->verifyCronOrAuth()) {
            return $this->forbidden('Geen toegang');
        }

        try {
            $stats = $this->automation->processContractExpiry();
            return $this->success([
                'message' => "Contracten: {$stats['warnings_sent']} waarschuwingen, {$stats['expired']} verlopen, {$stats['renewed']} vernieuwd, {$stats['errors']} fouten",
                'warnings_sent' => $stats['warnings_sent'],
                'expired' => $stats['expired'],
                'renewed' => $stats['renewed'],
                'errors' => $stats['errors'],
                'details' => $stats['details'],
            ]);
        } catch (\Exception $e) {
            return $this->handleInternalError('Contract verwerking mislukt', $e);
        }
    }

    /**
     * POST /api/v1/automation/low-stock
     */
    public function lowStock(): Response
    {
        if (!$this->verifyCronOrAuth()) {
            return $this->forbidden('Geen toegang');
        }

        try {
            $stats = $this->automation->processLowStockAlerts();
            $msg = $stats['alert_sent']
                ? "Lage voorraad: {$stats['low_items']} artikelen, alert verstuurd"
                : "Lage voorraad: {$stats['low_items']} artikelen, geen alert nodig";
            return $this->success([
                'message' => $msg,
                'low_items' => $stats['low_items'],
                'alert_sent' => $stats['alert_sent'],
                'errors' => $stats['errors'],
            ]);
        } catch (\Exception $e) {
            return $this->handleInternalError('Voorraad controle mislukt', $e);
        }
    }

    /**
     * POST /api/v1/automation/backup
     */
    public function backup(): Response
    {
        if (!$this->verifyCronOrAuth()) {
            return $this->forbidden('Geen toegang');
        }

        try {
            $stats = $this->automation->processBackup();
            if ($stats['success']) {
                return $this->success([
                    'message' => "Backup succesvol: {$stats['filename']} ({$this->formatBytes($stats['size'])})",
                    'filename' => $stats['filename'],
                    'size' => $stats['size'],
                    'size_human' => $this->formatBytes($stats['size']),
                    'cleaned' => $stats['cleaned'],
                ]);
            }
            return $this->error('Backup mislukt', 'BACKUP_ERROR', [], 500);
        } catch (\Exception $e) {
            return $this->handleInternalError('Backup mislukt', $e);
        }
    }

    /**
     * POST /api/v1/automation/cleanup
     */
    public function cleanup(): Response
    {
        if (!$this->verifyCronOrAuth()) {
            return $this->forbidden('Geen toegang');
        }

        try {
            $stats = $this->automation->processCleanup();

            // Verwijder verlopen rate limit records (ouder dan 1 uur)
            $rateLimitPurged = RateLimiter::purgeExpired(3600);

            $totalDeleted = array_sum($stats['deleted']) + $rateLimitPurged;
            return $this->success([
                'message'           => "Opschoning: {$totalDeleted} records verwijderd",
                'deleted'           => $stats['deleted'],
                'rate_limits_purged' => $rateLimitPurged,
                'errors'            => $stats['errors'],
            ]);
        } catch (\Exception $e) {
            return $this->handleInternalError('Opschoning mislukt', $e);
        }
    }

    /**
     * GET /api/v1/automation/status
     */
    public function status(): Response
    {
        if (!$this->verifyCronOrAuth()) {
            return $this->forbidden('Geen toegang');
        }

        try {
            $tasks = [
                'keuring_reminder' => 'Keuring Herinneringen',
                'invoice_overdue_reminder' => 'Vervallen Facturen',
                'contract_expiry_warning' => 'Contract Verloop',
                'low_stock_alert' => 'Lage Voorraad Alert',
            ];

            $status = [];
            $staleCount = 0;

            foreach ($tasks as $eventType => $label) {
                $last = \GaragePro\Core\Database::fetchOne("
                    SELECT status, sent_at, created_at
                    FROM notifications_log
                    WHERE event_type = ?
                    ORDER BY created_at DESC
                    LIMIT 1
                ", [$eventType]);

                // Stale = > 48 uur geen run
                $isStale = false;
                $hoursSince = null;
                if ($last && $last['created_at']) {
                    $hoursSince = round((time() - strtotime($last['created_at'])) / 3600, 1);
                    $isStale = $hoursSince > 48;
                } else {
                    $isStale = true;
                }
                if ($isStale) {
                    $staleCount++;
                }

                $status[$eventType] = [
                    'label' => $label,
                    'last_run' => $last['created_at'] ?? null,
                    'last_status' => $last['status'] ?? 'NEVER',
                    'hours_since_last_run' => $hoursSince,
                    'is_stale' => $isStale,
                ];
            }

            // Backup status
            $lastBackup = null;
            try {
                $lastBackup = \GaragePro\Core\Database::fetchOne(
                    "SELECT filename, size_bytes, created_at FROM backup_log ORDER BY created_at DESC LIMIT 1"
                );
            } catch (\Exception $e) {
                // backup_log tabel bestaat misschien nog niet
            }

            $backupHoursSince = null;
            $backupStale = true;
            if ($lastBackup && $lastBackup['created_at']) {
                $backupHoursSince = round((time() - strtotime($lastBackup['created_at'])) / 3600, 1);
                $backupStale = $backupHoursSince > 48;
            }

            $status['backup'] = [
                'label' => 'Database Backup',
                'last_run' => $lastBackup['created_at'] ?? null,
                'last_file' => $lastBackup['filename'] ?? null,
                'last_size' => $lastBackup ? $this->formatBytes((int)$lastBackup['size_bytes']) : null,
                'hours_since_last_run' => $backupHoursSince,
                'is_stale' => $backupStale,
            ];

            // Cron overall health
            $lastAnyNotification = \GaragePro\Core\Database::fetchOne(
                "SELECT MAX(created_at) as last_run FROM notifications_log
                 WHERE event_type IN ('keuring_reminder','invoice_overdue_reminder','contract_expiry_warning','low_stock_alert')"
            );

            $cronHealth = 'never_ran';
            $cronHoursSince = null;
            if ($lastAnyNotification && $lastAnyNotification['last_run']) {
                $cronHoursSince = round((time() - strtotime($lastAnyNotification['last_run'])) / 3600, 1);
                if ($cronHoursSince < 26) {
                    $cronHealth = 'healthy';
                } elseif ($cronHoursSince < 48) {
                    $cronHealth = 'warning';
                } else {
                    $cronHealth = 'stale';
                }
            }

            // Overdue invoice count
            $overdue = \GaragePro\Core\Database::fetchOne(
                "SELECT COUNT(*) as cnt FROM invoices WHERE payment_status = 'vervallen' AND deleted_at IS NULL"
            );
            $lowStock = \GaragePro\Core\Database::fetchOne(
                "SELECT COUNT(*) as cnt FROM stock_items WHERE quantity <= minimum_quantity AND quantity >= 0 AND is_active = 1"
            );
            $expiringContracts = null;
            try {
                $expiringContracts = \GaragePro\Core\Database::fetchOne(
                    "SELECT COUNT(*) as cnt FROM contracts WHERE status = 'actief' AND end_date BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL 30 DAY)"
                );
            } catch (\Exception $e) {
                // contracts tabel kan ontbreken
            }

            return $this->success([
                'tasks' => $status,
                'cron_health' => [
                    'status' => $cronHealth,
                    'hours_since_last_activity' => $cronHoursSince,
                    'stale_tasks' => $staleCount,
                ],
                'summary' => [
                    'overdue_invoices' => (int)($overdue['cnt'] ?? 0),
                    'low_stock_items' => (int)($lowStock['cnt'] ?? 0),
                    'expiring_contracts' => (int)($expiringContracts['cnt'] ?? 0),
                ],
            ]);
        } catch (\Exception $e) {
            $this->logger->error('Automation status error', ['error' => $e->getMessage()]);
            return $this->error('Status ophalen mislukt', 'INTERNAL_ERROR', [], 500);
        }
    }

    // ========================================================================
    // HELPERS
    // ========================================================================

    private function verifyCronOrAuth(): bool
    {
        return $this->verifyCronOrAdmin();
    }

    private function formatBytes(int $bytes): string
    {
        if ($bytes >= 1073741824) {
            return number_format($bytes / 1073741824, 2) . ' GB';
        }
        if ($bytes >= 1048576) {
            return number_format($bytes / 1048576, 2) . ' MB';
        }
        if ($bytes >= 1024) {
            return number_format($bytes / 1024, 2) . ' KB';
        }
        return $bytes . ' B';
    }
}
