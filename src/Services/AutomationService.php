<?php

declare(strict_types=1);

namespace GaragePro\Services;

use GaragePro\Core\Database;
use GaragePro\Core\Logger;

/**
 * AutomationService — Geautomatiseerde taken die via cron draaien
 *
 * 1) Vervallen facturen markeren (due_date verstreken)
 * 2) Factuur-herinnering e-mail (7 dagen na vervaldatum)
 * 3) Contract-verloop detectie + waarschuwingsmails
 * 4) Lage voorraad alerts naar admin
 * 5) Automatische database backup naar schijf
 * 6) Log-opschoning (> 12 maanden)
 */
class AutomationService
{
    /**
     * Expliciete retentie per log/audit-tabel (maanden).
     * Audit-sporen vallen NIET onder de algemene 12-maanden
     * log-opschoning: garageregister-, Peppol- en factuurmail-audit
     * volgen de 10-jarige boekhoud-/btw-bewaarplicht;
     * security-audit 24 maanden (forensisch, daarna PII-minimalisatie).
     *
     * @var array<string, array{column: string, months: int}>
     */
    public const RETENTION = [
        'notifications_log' => ['column' => 'created_at', 'months' => 12],
        'customer_portal_log' => ['column' => 'created_at', 'months' => 12],
        'backup_log' => ['column' => 'created_at', 'months' => 12],
        'garage_register_audit' => ['column' => 'created_at', 'months' => 120],
        'peppol_log' => ['column' => 'created_at', 'months' => 120],
        'invoice_emails' => ['column' => 'sent_at', 'months' => 120],
        'security_audit_log' => ['column' => 'created_at', 'months' => 24],
    ];

    /** @return array<string, int> tabel => retentie in maanden */
    public static function retentionMonths(): array
    {
        return array_map(static fn(array $r): int => $r['months'], self::RETENTION);
    }

    private Logger $logger;

    public function __construct()
    {
        $this->logger = new Logger('automation');
    }

    // ========================================================================
    // 1) VERVALLEN FACTUREN
    // ========================================================================

    /**
     * Markeer facturen als 'vervallen' als due_date verstreken is
     * en de factuur status 'verstuurd' is (niet concept, niet betaald).
     * Stuurt ook herinneringsmail als factuur > 7 dagen vervallen.
     */
    public function processOverdueInvoices(): array
    {
        $stats = ['marked' => 0, 'reminders_sent' => 0, 'errors' => 0, 'details' => []];

        try {
            // 1a) Markeer facturen als vervallen
            $result = Database::execute(
                "UPDATE invoices
                 SET payment_status = 'vervallen', updated_at = NOW()
                 WHERE payment_status IN ('open', 'verstuurd', 'deels_betaald')
                   AND due_date IS NOT NULL
                   AND due_date < CURDATE()
                   AND deleted_at IS NULL"
            );
            $stats['marked'] = $result->rowCount();

            if ($stats['marked'] > 0) {
                $this->logger->info("Facturen als vervallen gemarkeerd", ['count' => $stats['marked']]);
            }

            // 1b) Stuur herinnering voor facturen die > 7 dagen vervallen zijn
            //     en waar nog geen herinnering voor gestuurd is
            $overdueInvoices = Database::fetchAll("
                SELECT i.id, i.invoice_number, i.total AS total_amount, i.due_date,
                       i.customer_id, c.name AS customer_name,
                       c.email as customer_email
                FROM invoices i
                LEFT JOIN customers c ON i.customer_id = c.id
                WHERE i.payment_status = 'vervallen'
                  AND i.due_date < DATE_SUB(CURDATE(), INTERVAL 7 DAY)
                  AND i.deleted_at IS NULL
                  AND c.email IS NOT NULL
                  AND c.email != ''
                  AND NOT EXISTS (
                      SELECT 1 FROM notifications_log nl
                      WHERE nl.event_type = 'invoice_overdue_reminder'
                        AND nl.reference_type = 'invoice'
                        AND nl.reference_id = i.id
                        AND nl.status = 'SENT'
                  )
            ") ?: [];

            foreach ($overdueInvoices as $inv) {
                try {
                    $this->sendOverdueReminder($inv);
                    $stats['reminders_sent']++;
                    $stats['details'][] = [
                        'invoice' => $inv['invoice_number'],
                        'email' => $inv['customer_email'],
                        'action' => 'reminder_sent'
                    ];
                } catch (\Exception $e) {
                    $stats['errors']++;
                    $this->logger->error("Herinnering mislukt", [
                        'invoice' => $inv['invoice_number'],
                        'error' => $e->getMessage()
                    ]);
                }
            }
        } catch (\Exception $e) {
            $stats['errors']++;
            $this->logger->error("processOverdueInvoices fout", ['error' => $e->getMessage()]);
        }

        return $stats;
    }

    private function sendOverdueReminder(array $invoice): void
    {
        $business = $this->getBusinessInfo();
        $daysOverdue = (int)((time() - strtotime($invoice['due_date'])) / 86400);

        $subject = "Herinnering: Factuur {$invoice['invoice_number']} — {$daysOverdue} dagen vervallen";
        $textBody = $this->buildOverdueText($invoice, $business, $daysOverdue);
        $htmlBody = $this->buildOverdueHtml($invoice, $business, $daysOverdue);

        $logId = $this->logNotification(
            $invoice['customer_email'],
            'invoice_overdue_reminder',
            $subject,
            $textBody,
            'invoice',
            (int)$invoice['id']
        );

        $emailService = new EmailService();
        $result = $emailService->send(
            $invoice['customer_email'],
            $subject,
            $htmlBody,
            $textBody
        );

        $this->updateNotificationStatus($logId, $result['success'] ? 'SENT' : 'FAILED', $result['error'] ?? null);
    }

    // ========================================================================
    // 2) CONTRACT VERLOOP
    // ========================================================================

    /**
     * Verwerk contracten:
     * - Stuur waarschuwing 30 dagen voor end_date
     * - Markeer als 'verlopen' na end_date
     * - Auto-renewal als ingesteld
     */
    public function processContractExpiry(): array
    {
        $stats = ['warnings_sent' => 0, 'expired' => 0, 'renewed' => 0, 'errors' => 0, 'details' => []];

        try {
            // 2a) Waarschuwingsmail 30 dagen voor verloop (eenmalig)
            $expiringContracts = Database::fetchAll("
                SELECT ct.id, ct.contract_number, ct.customer_id, ct.customer_name,
                       ct.type, ct.end_date, ct.auto_renewal, ct.amount, ct.frequency,
                       c.email as customer_email
                FROM contracts ct
                LEFT JOIN customers c ON ct.customer_id = c.id
                WHERE ct.status = 'actief'
                  AND ct.warning_sent = 0
                  AND ct.end_date BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL 30 DAY)
                  AND c.email IS NOT NULL AND c.email != ''
            ") ?: [];

            foreach ($expiringContracts as $contract) {
                try {
                    $this->sendContractWarning($contract);
                    Database::execute(
                        "UPDATE contracts SET warning_sent = 1, updated_at = NOW() WHERE id = ?",
                        [(int)$contract['id']]
                    );
                    $stats['warnings_sent']++;
                    $stats['details'][] = [
                        'contract' => $contract['contract_number'],
                        'action' => 'warning_sent',
                        'end_date' => $contract['end_date']
                    ];
                } catch (\Exception $e) {
                    $stats['errors']++;
                    $this->logger->error("Contract waarschuwing mislukt", [
                        'contract' => $contract['contract_number'],
                        'error' => $e->getMessage()
                    ]);
                }
            }

            // 2b) Verlopen contracten markeren
            $expiredResult = Database::execute(
                "UPDATE contracts
                 SET status = 'verlopen', updated_at = NOW()
                 WHERE status = 'actief'
                   AND auto_renewal = 0
                   AND end_date < CURDATE()"
            );
            $stats['expired'] = $expiredResult->rowCount();

            // 2c) Auto-renewal: vernieuw contract met dezelfde periode
            $renewableContracts = Database::fetchAll("
                SELECT id, contract_number, start_date, end_date, frequency
                FROM contracts
                WHERE status = 'actief'
                  AND auto_renewal = 1
                  AND end_date < CURDATE()
            ") ?: [];

            foreach ($renewableContracts as $contract) {
                try {
                    $oldEnd = $contract['end_date'];
                    $period = $this->frequencyToInterval($contract['frequency'] ?? 'jaarlijks');
                    $newStart = date('Y-m-d', (int) strtotime($oldEnd . ' +1 day'));
                    $newEnd = date('Y-m-d', (int) strtotime($oldEnd . " + {$period}"));
                    while ($newEnd < date('Y-m-d')) {
                        $newStart = date('Y-m-d', (int) strtotime($newEnd . ' +1 day'));
                        $newEnd = date('Y-m-d', (int) strtotime($newEnd . " + {$period}"));
                    }

                    Database::execute(
                        "UPDATE contracts SET start_date = ?, end_date = ?, warning_sent = 0, renewal_status = 'renewed', updated_at = NOW() WHERE id = ?",
                        [$newStart, $newEnd, (int)$contract['id']]
                    );
                    $stats['renewed']++;
                    $stats['details'][] = [
                        'contract' => $contract['contract_number'],
                        'action' => 'renewed',
                        'new_end_date' => $newEnd
                    ];
                } catch (\Exception $e) {
                    $stats['errors']++;
                    $this->logger->error("Contract vernieuwing mislukt", [
                        'contract' => $contract['contract_number'],
                        'error' => $e->getMessage()
                    ]);
                }
            }
            // 2d) Auto-invoice: 1 factuur per periode, idempotent via last_auto_invoice_period
            $stats['auto_invoiced'] = 0;
            $due = Database::fetchAll(
                "SELECT id, contract_number, customer_id, amount, frequency, start_date, last_auto_invoice_period
                 FROM contracts
                 WHERE status = 'actief' AND auto_invoice = 1 AND customer_id IS NOT NULL
                   AND start_date <= CURDATE() AND end_date >= CURDATE()"
            ) ?: [];
            foreach ($due as $contract) {
                // Periode vanaf de contract-startdatum (kalenderperiode
                // van het contract), niet vanaf 1 januari.
                $periodKey = self::contractPeriodKey(
                    (string) $contract['start_date'],
                    (string) $contract['frequency'],
                    date('Y-m-d')
                );
                if ($periodKey === null || ($contract['last_auto_invoice_period'] ?? null) === $periodKey) {
                    continue;
                }
                // Claim + factuur in één transactie: faalt de insert,
                // dan rolt de claim mee terug en wordt de periode niet
                // overgeslagen zonder factuur.
                $ownTx = !Database::inTransaction();
                try {
                    if ($ownTx) {
                        Database::beginTransaction();
                    }
                    $claim = Database::execute(
                        "UPDATE contracts SET last_auto_invoice_period = ? WHERE id = ?
                         AND (last_auto_invoice_period IS NULL OR last_auto_invoice_period <> ?)",
                        [$periodKey, (int) $contract['id'], $periodKey]
                    );
                    if ($claim->rowCount() === 0) {
                        if ($ownTx) {
                            Database::rollback();
                        }
                        continue;
                    }
                    $amount = round((float) $contract['amount'], 2);
                    $totals = CompanySettings::totalsFromLines([
                        ['quantity' => 1, 'unit_price' => $amount],
                    ]);
                    Database::execute(
                        "INSERT INTO invoices (invoice_number, type, customer_id, subtotal, vat_amount, total,
                            payment_status, issue_date, due_date, notes, created_at, updated_at)
                         VALUES (?, 'factuur', ?, ?, ?, ?, 'concept', CURDATE(), DATE_ADD(CURDATE(), INTERVAL ? DAY), ?, NOW(), NOW())",
                        ['TMP-' . bin2hex(random_bytes(6)), (int) $contract['customer_id'],
                         $totals['subtotal'], $totals['vat_amount'], $totals['total'],
                         CompanySettings::paymentDays(),
                         'Contract ' . $contract['contract_number'] . ' periode ' . $periodKey]
                    );
                    $invId = (int) Database::getInstance()->lastInsertId();
                    Database::execute(
                        'UPDATE invoices SET invoice_number = ?, structured_reference = ? WHERE id = ?',
                        [
                            CompanySettings::invoiceNumber($invId),
                            BelgianInvoice::structuredReference($invId),
                            $invId,
                        ]
                    );
                    Database::execute(
                        "INSERT INTO invoice_lines (invoice_id, description, quantity, unit_price, vat_percentage, created_at)
                         VALUES (?, ?, 1, ?, ?, NOW())",
                        [$invId, 'Contract ' . $contract['contract_number'] . ' (' . $periodKey . ')',
                         $amount, CompanySettings::vatRate()]
                    );
                    if ($ownTx) {
                        Database::commit();
                    }
                    $stats['auto_invoiced']++;
                } catch (\Throwable $e) {
                    if ($ownTx) {
                        Database::rollback();
                    }
                    $stats['errors']++;
                    $this->logger->error('Contract auto-invoice mislukt', ['error' => $e->getMessage()]);
                }
            }
        } catch (\Exception $e) {
            $stats['errors']++;
            $this->logger->error("processContractExpiry fout", ['error' => $e->getMessage()]);
        }

        return $stats;
    }


    /**
     * Huidige factuurperiode van een contract, gerekend vanaf de
     * startdatum: maandelijks = start + n maanden, driemaandelijks =
     * start + n*3, jaarlijks = start + n*12. Sleutel = periodestart
     * (Y-m-d), zodat een contract dat op de 15e start ook op de 15e
     * factureert in plaats van op de 1e van de kalendermaand.
     */
    public static function contractPeriodKey(string $startDate, string $frequency, string $today): ?string
    {
        $start = \DateTimeImmutable::createFromFormat('Y-m-d', $startDate);
        $now = \DateTimeImmutable::createFromFormat('Y-m-d', $today);
        if ($start === false || $now === false || $now < $start) {
            return null;
        }
        $stepMonths = match ($frequency) {
            'jaarlijks' => 12,
            'driemaandelijks' => 3,
            default => 1,
        };
        $months = ((int) $now->format('Y') - (int) $start->format('Y')) * 12
            + ((int) $now->format('n') - (int) $start->format('n'));
        if ((int) $now->format('j') < (int) $start->format('j')) {
            $months--;
        }
        $periodIndex = intdiv(max(0, $months), $stepMonths);
        return $start->modify('+' . ($periodIndex * $stepMonths) . ' months')->format('Y-m-d');
    }

    private function sendContractWarning(array $contract): void
    {
        $business = $this->getBusinessInfo();
        $daysLeft = (int)((strtotime($contract['end_date']) - time()) / 86400);

        $subject = "Contract {$contract['contract_number']} verloopt over {$daysLeft} dagen";
        $textBody = $this->buildContractWarningText($contract, $business, $daysLeft);
        $htmlBody = $this->buildContractWarningHtml($contract, $business, $daysLeft);

        $logId = $this->logNotification(
            $contract['customer_email'],
            'contract_expiry_warning',
            $subject,
            $textBody,
            'contract',
            (int)$contract['id']
        );

        $emailService = new EmailService();
        $result = $emailService->send($contract['customer_email'], $subject, $htmlBody, $textBody);
        $this->updateNotificationStatus($logId, $result['success'] ? 'SENT' : 'FAILED', $result['error'] ?? null);
    }

    // ========================================================================
    // 3) LAGE VOORRAAD ALERT
    // ========================================================================

    /**
     * Check voorraad en stuur alert naar admin als items onder minimum zitten.
     * Stuurt max 1 alert per dag (controleert notifications_log).
     */
    public function processLowStockAlerts(): array
    {
        $stats = ['low_items' => 0, 'alert_sent' => false, 'errors' => 0];

        try {
            // Check of we vandaag al een alert stuurden
            $alreadySent = Database::fetchOne("
                SELECT COUNT(*) as cnt FROM notifications_log
                WHERE event_type = 'low_stock_alert'
                  AND DATE(created_at) = CURDATE()
                  AND status = 'SENT'
            ");
            if ($alreadySent && (int)$alreadySent['cnt'] > 0) {
                $stats['alert_sent'] = false;
                return $stats;
            }

            $lowItems = Database::fetchAll("
                SELECT id, part_code, part_name, quantity, minimum_quantity,
                       (minimum_quantity - quantity) as needed
                FROM stock_items
                WHERE quantity <= minimum_quantity
                  AND quantity >= 0
                  AND is_active = 1
                ORDER BY (minimum_quantity - quantity) DESC
            ") ?: [];

            $stats['low_items'] = count($lowItems);

            if (count($lowItems) === 0) {
                return $stats;
            }

            // Stuur naar admin
            $adminEmail = $this->getAdminEmail();
            if (empty($adminEmail)) {
                $this->logger->warning("Low stock: geen admin e-mail gevonden");
                return $stats;
            }

            $subject = "GaragePro: " . count($lowItems) . " artikel(en) onder minimumvoorraad";
            $textBody = $this->buildLowStockText($lowItems);
            $htmlBody = $this->buildLowStockHtml($lowItems);

            $logId = $this->logNotification($adminEmail, 'low_stock_alert', $subject, $textBody, 'stock', 0);

            $emailService = new EmailService();
            $result = $emailService->send($adminEmail, $subject, $htmlBody, $textBody);
            $this->updateNotificationStatus($logId, $result['success'] ? 'SENT' : 'FAILED', $result['error'] ?? null);

            $stats['alert_sent'] = $result['success'];
        } catch (\Exception $e) {
            $stats['errors']++;
            $this->logger->error("processLowStockAlerts fout", ['error' => $e->getMessage()]);
        }

        return $stats;
    }

    // ========================================================================
    // 4) DATABASE BACKUP
    // ========================================================================

    /**
     * Maak een dagelijkse database backup als SQL dump op schijf.
     * Houdt maximaal 30 backups (rotatie).
     */
    public function processBackup(): array
    {
        \GaragePro\Config\DemoMode::assertNotDemo('Automatisering');
        $stats = ['success' => false, 'filename' => '', 'size' => 0, 'errors' => 0, 'cleaned' => 0];
        $defaultsFile = '';

        try {
            $backupDir = dirname(__DIR__, 2) . '/backups';
            if (!is_dir($backupDir)) {
                mkdir($backupDir, 0750, true);
            }

            // Random suffix: twee backups in dezelfde seconde
            // (cron + handmatig) overschrijven elkaar niet.
            $filename = "garagepro_" . date('Y-m-d_His')
                . "_" . bin2hex(random_bytes(3)) . ".sql";
            $filepath = $backupDir . '/' . $filename;

            // Get DB credentials from config
            $config = \GaragePro\Config\Config::getInstance();
            $dbHost = $config->get('database.host', 'localhost');
            $dbName = $config->get('database.name', 'garagepro');
            $dbUser = $config->get('database.user', 'root');
            $dbPass = $config->get('database.password', '');

            // Write temporary defaults file to avoid password in process list (ps aux)
            $tmpDefaults = tempnam(sys_get_temp_dir(), 'gp_backup_');
            if ($tmpDefaults === false) {
                throw new \RuntimeException('Kan geen tijdelijk bestand aanmaken voor backup');
            }
            $defaultsFile = $tmpDefaults;
            file_put_contents($defaultsFile, "[mysqldump]\nuser={$dbUser}\npassword={$dbPass}\nhost={$dbHost}\n");
            chmod($defaultsFile, 0600);

            // Build mysqldump command — wachtwoord zit in defaults file, niet in process list.
            // Harde timeout (5 min): hangende dump blokkeert geen worker.
            $run = \GaragePro\Utils\ProcessRunner::run(
                [
                    'mysqldump',
                    '--defaults-extra-file=' . $defaultsFile,
                    '--skip-ssl',
                    '--single-transaction',
                    '--routines',
                    '--triggers',
                    $dbName,
                ],
                300,
                $filepath
            );
            $errorOutput = $run['stderr'];
            $exitCode = $run['exit'];

            // Verwijder defaults file onmiddellijk na gebruik
            @unlink($defaultsFile);

            if ($exitCode !== 0) {
                $stats['errors']++;
                $this->logger->error("Backup mislukt", ['exit_code' => $exitCode, 'error' => $errorOutput]);
                if (file_exists($filepath)) {
                    @unlink($filepath);
                }
                return $stats;
            }

            // Controleer of dump niet leeg is
            if (!file_exists($filepath) || filesize($filepath) < 100) {
                $stats['errors']++;
                $this->logger->error("Backup bestand is leeg of te klein", ['file' => $filepath]);
                @unlink($filepath);
                return $stats;
            }

            // Compress met native PHP gzencode (veiliger dan shell exec)
            $gzFile = $filepath . '.gz';

            $sqlContent = file_get_contents($filepath);
            if ($sqlContent === false) {
                $this->logger->warning("Kan backup bestand niet lezen voor compressie");
            } else {
                $compressed = gzencode($sqlContent, 9);  // Maximale compressie
                if ($compressed !== false && file_put_contents($gzFile, $compressed) !== false) {
                    unlink($filepath);  // Verwijder ongecomprimeerde versie
                    $filepath = $gzFile;
                    $filename .= '.gz';
                } else {
                    $this->logger->warning("Compressie mislukt, behouden ongecomprimeerde backup");
                }
            }

            // Dump bevat alle bedrijfsdata: alleen eigenaar mag
            // lezen. Sidecar met SHA-256 zodat corruptie/geknoei
            // vóór een restore opvalt (sha256sum -c). Versleuteling
            // en offsite kopie blijven operator-taken.
            chmod($filepath, 0600);
            $sha256 = (string) hash_file('sha256', $filepath);
            $sidecar = $filepath . '.sha256';
            file_put_contents($sidecar, $sha256 . '  ' . $filename . "\n");
            chmod($sidecar, 0600);

            $stats['success'] = true;
            $stats['filename'] = $filename;
            $stats['size'] = filesize($filepath);
            $stats['sha256'] = $sha256;

            // Log to backup_log table
            try {
                Database::execute(
                    "INSERT INTO backup_log (type, filename, size_bytes, tables_included, created_by) VALUES (?, ?, ?, ?, ?)",
                    ['full', $filename, $stats['size'], 'all', 'cron']
                );
            } catch (\Exception $e) {
                // Non-critical
            }

            $this->logger->info("Backup succesvol", ['file' => $filename, 'size' => $stats['size']]);

            // Rotation: verwijder backups ouder dan 30 dagen
            $files = glob($backupDir . '/garagepro_*.sql*');
            if ($files) {
                $threshold = time() - (30 * 86400);
                foreach ($files as $file) {
                    if (filemtime($file) < $threshold) {
                        unlink($file);
                        $stats['cleaned']++;
                    }
                }
            }
        } catch (\Exception $e) {
            $stats['errors']++;
            $this->logger->error("processBackup fout", ['error' => $e->getMessage()]);
        }

        return $stats;
    }

    // ========================================================================
    // 5) LOG OPSCHONING
    // ========================================================================

    /**
     * Verwijder logs volgens de expliciete retentie per tabel
     * (self::RETENTION): gewone logs 12 maanden, audit-sporen
     * 24 maanden tot 10 jaar — nooit mee in de 12-maanden cleanup.
     * Anonimiseer PII in logs ouder dan 6 maanden (GDPR data minimalisatie).
     */
    public function processCleanup(): array
    {
        \GaragePro\Config\DemoMode::assertNotDemo('Automatisering');
        $stats = ['deleted' => [], 'anonymized' => [], 'errors' => 0];

        // ── Stap 1: Anonimiseer PII in logs ouder dan 6 maanden ──
        // (behoud audit trail maar strip persoonsgegevens)
        try {
            $result = Database::execute(
                "UPDATE notifications_log SET
                    recipient_email = 'anonymized@retention',
                    body = '[GDPR data retention — geanonimiseerd]'
                 WHERE created_at < DATE_SUB(CURDATE(), INTERVAL 6 MONTH)
                   AND recipient_email != 'anonymized@retention'
                   AND recipient_email != 'gdpr-erased@removed'"
            );
            $stats['anonymized']['notifications_log'] = $result->rowCount();
        } catch (\Exception $e) {
            $stats['errors']++;
            $this->logger->error("GDPR anonimisatie fout", ['table' => 'notifications_log', 'error' => $e->getMessage()]);
        }

        try {
            $result = Database::execute(
                "UPDATE customer_portal_log SET
                    ip_address = '0.0.0.0',
                    user_agent = 'GDPR retention',
                    metadata = NULL
                 WHERE created_at < DATE_SUB(CURDATE(), INTERVAL 6 MONTH)
                   AND ip_address != '0.0.0.0'"
            );
            $stats['anonymized']['customer_portal_log'] = $result->rowCount();
        } catch (\Exception $e) {
            $stats['errors']++;
            $this->logger->error("GDPR anonimisatie fout", ['table' => 'customer_portal_log', 'error' => $e->getMessage()]);
        }

        if (array_sum($stats['anonymized']) > 0) {
            $this->logger->info("GDPR data retention anonimisatie", $stats['anonymized']);
        }

        // ── Stap 2: Verwijder logs volgens retentie per tabel ──
        foreach (self::RETENTION as $table => $retention) {
            $column = $retention['column'];
            $months = $retention['months'];
            try {
                $result = Database::execute(
                    "DELETE FROM `{$table}` WHERE `{$column}` < DATE_SUB(CURDATE(), INTERVAL ? MONTH)",
                    [$months]
                );
                $count = $result->rowCount();
                $stats['deleted'][$table] = $count;

                if ($count > 0) {
                    $this->logger->info("Log opschoning", ['table' => $table, 'deleted' => $count]);
                }
            } catch (\Exception $e) {
                $stats['errors']++;
                $this->logger->error("Cleanup fout", ['table' => $table, 'error' => $e->getMessage()]);
            }
        }

        // Clean old backup files (safety net)
        try {
            $backupDir = dirname(__DIR__, 2) . '/backups';
            if (is_dir($backupDir)) {
                $threshold = time() - (30 * 86400);
                $files = glob($backupDir . '/garagepro_*.sql*') ?: [];
                $cleaned = 0;
                foreach ($files as $file) {
                    if (filemtime($file) < $threshold) {
                        unlink($file);
                        $cleaned++;
                    }
                }
                $stats['deleted']['old_backup_files'] = $cleaned;
            }
        } catch (\Exception $e) {
            // Non-critical
        }

        return $stats;
    }

    // ========================================================================
    // HELPERS
    // ========================================================================

    private function getBusinessInfo(): array
    {
        $settings = Database::fetchOne("SELECT * FROM company_settings LIMIT 1");

        if (!$settings) {
            $this->logger->warning('company_settings tabel is leeg — voer migration_v11 uit');
            return [
                'name' => '', 'email' => '', 'tel' => '',
                'address' => '', 'iban' => '', 'bic' => '',
                'bank' => '', 'vat' => '',
            ];
        }

        // Support zowel 'address' als 'street' kolomnaam (backward compatible)
        $street = $settings['address'] ?? $settings['street'] ?? '';
        $postalCode = $settings['postal_code'] ?? '';
        $city = $settings['city'] ?? '';
        $fullAddress = trim("{$street}, {$postalCode} {$city}", ', ');

        return [
            'name' => $settings['company_name'] ?? '',
            'email' => $settings['email'] ?? '',
            'tel' => $settings['phone'] ?? '',
            'address' => $fullAddress,
            'iban' => $settings['iban'] ?? '',
            'bic' => $settings['bic'] ?? '',
            'bank' => $settings['bank_name'] ?? '',
            'vat' => $settings['vat_number'] ?? '',
        ];
    }

    private function getAdminEmail(): string
    {
        $admin = Database::fetchOne("SELECT email FROM users WHERE role = 'admin' AND is_active = 1 ORDER BY id ASC LIMIT 1");
        return $admin['email'] ?? '';
    }

    private function frequencyToInterval(string $frequency): string
    {
        return match ($frequency) {
            'maandelijks' => '1 month',
            'driemaandelijks' => '3 months',
            'jaarlijks' => '1 year',
            default => '1 year',
        };
    }

    private function logNotification(string $email, string $eventType, string $subject, string $body, string $refType, int $refId): int
    {
        Database::execute(
            "INSERT INTO notifications_log (recipient_email, event_type, subject, body, channel, status, reference_type, reference_id, created_at)
             VALUES (?, ?, ?, ?, 'email', 'PENDING', ?, ?, NOW())",
            [$email, $eventType, $subject, $body, $refType, $refId]
        );
        return (int)Database::lastInsertId();
    }

    private function updateNotificationStatus(int $id, string $status, ?string $error = null): void
    {
        Database::execute(
            "UPDATE notifications_log SET status = ?, error_message = ?, sent_at = CASE WHEN ? = 'SENT' THEN NOW() ELSE sent_at END WHERE id = ?",
            [$status, $error, $status, $id]
        );
    }

    // ========================================================================
    // EMAIL TEMPLATES
    // ========================================================================

    private function buildOverdueText(array $inv, array $b, int $days): string
    {
        return "Beste {$inv['customer_name']},\n\n"
            . "Wij stellen vast dat factuur {$inv['invoice_number']} van EUR " . number_format((float)$inv['total_amount'], 2, ',', '.') . " "
            . "reeds {$days} dagen vervallen is (vervaldatum: {$inv['due_date']}).\n\n"
            . "Gelieve het openstaand bedrag zo spoedig mogelijk te voldoen op:\n"
            . "IBAN: {$b['iban']}\n"
            . "BIC: {$b['bic']}\n"
            . "Met vermelding van factuurnummer {$inv['invoice_number']}\n\n"
            . "Heeft u reeds betaald? Dan mag u dit bericht negeren.\n"
            . "Vragen? Neem contact op via {$b['email']} of {$b['tel']}.\n\n"
            . "Met vriendelijke groeten,\n{$b['name']}";
    }

    private function buildOverdueHtml(array $inv, array $b, int $days): string
    {
        $amount = number_format((float)$inv['total_amount'], 2, ',', '.');
        return '<div style="font-family:Arial,sans-serif;max-width:600px;margin:0 auto;background:#0F172A;color:#E2E8F0;border-radius:12px;overflow:hidden;">'
            . '<div style="background:linear-gradient(135deg,#1E293B,#334155);padding:24px;text-align:center;">'
            . '<h1 style="margin:0;color:#F97316;font-size:22px;">Betalingsherinnering</h1>'
            . '<p style="margin:8px 0 0;color:#93C5FD;font-size:14px;">Factuur ' . $inv['invoice_number'] . '</p>'
            . '</div>'
            . '<div style="padding:24px;">'
            . '<p>Beste ' . \GaragePro\Utils\Html::e($inv['customer_name']) . ',</p>'
            . '<p>Wij stellen vast dat onderstaande factuur reeds <strong style="color:#F97316;">' . $days . ' dagen</strong> vervallen is:</p>'
            . '<table style="width:100%;border-collapse:collapse;margin:16px 0;">'
            . '<tr><td style="padding:8px;color:#94A3B8;">Factuurnummer</td><td style="padding:8px;font-weight:bold;">' . $inv['invoice_number'] . '</td></tr>'
            . '<tr><td style="padding:8px;color:#94A3B8;">Bedrag</td><td style="padding:8px;font-weight:bold;color:#F97316;">&euro;' . $amount . '</td></tr>'
            . '<tr><td style="padding:8px;color:#94A3B8;">Vervaldatum</td><td style="padding:8px;">' . $inv['due_date'] . '</td></tr>'
            . '</table>'
            . '<p>Gelieve het bedrag te voldoen op:</p>'
            . '<p style="background:#1E293B;padding:12px;border-radius:8px;font-family:monospace;">IBAN: ' . $b['iban'] . '<br>BIC: ' . $b['bic'] . '<br>Mededeling: ' . $inv['invoice_number'] . '</p>'
            . '<p style="color:#94A3B8;font-size:13px;">Heeft u reeds betaald? Dan mag u dit bericht negeren.</p>'
            . '</div>'
            . '<div style="background:#1E293B;padding:16px;text-align:center;font-size:12px;color:#64748B;">'
            . \GaragePro\Utils\Html::e($b['name']) . ' &mdash; ' . \GaragePro\Utils\Html::e($b['address']) . '<br>'
            . '<a href="mailto:' . $b['email'] . '" style="color:#94A3B8;">' . $b['email'] . '</a> | ' . $b['tel']
            . '</div></div>';
    }

    private function buildContractWarningText(array $c, array $b, int $days): string
    {
        $typeLabel = ucfirst($c['type'] ?? 'onderhoud');
        $renewal = ($c['auto_renewal'] ?? 0) ? 'Ja (automatisch)' : 'Nee';
        return "Beste {$c['customer_name']},\n\n"
            . "Uw {$typeLabel}-contract ({$c['contract_number']}) verloopt over {$days} dagen op {$c['end_date']}.\n\n"
            . "Contract details:\n"
            . "- Type: {$typeLabel}\n"
            . "- Bedrag: EUR " . number_format((float)$c['amount'], 2, ',', '.') . " ({$c['frequency']})\n"
            . "- Automatische vernieuwing: {$renewal}\n\n"
            . "Wilt u uw contract verlengen of wijzigen? Neem contact op via {$b['email']} of {$b['tel']}.\n\n"
            . "Met vriendelijke groeten,\n{$b['name']}";
    }

    private function buildContractWarningHtml(array $c, array $b, int $days): string
    {
        $typeLabel = ucfirst($c['type'] ?? 'onderhoud');
        $amount = number_format((float)$c['amount'], 2, ',', '.');
        $renewal = ($c['auto_renewal'] ?? 0) ? '<span style="color:#22C55E;">Ja (automatisch)</span>' : '<span style="color:#F97316;">Nee</span>';
        return '<div style="font-family:Arial,sans-serif;max-width:600px;margin:0 auto;background:#0F172A;color:#E2E8F0;border-radius:12px;overflow:hidden;">'
            . '<div style="background:linear-gradient(135deg,#1E293B,#334155);padding:24px;text-align:center;">'
            . '<h1 style="margin:0;color:#F59E0B;font-size:22px;">Contract Verloopt Binnenkort</h1>'
            . '<p style="margin:8px 0 0;color:#93C5FD;font-size:14px;">' . $c['contract_number'] . '</p>'
            . '</div>'
            . '<div style="padding:24px;">'
            . '<p>Beste ' . \GaragePro\Utils\Html::e($c['customer_name']) . ',</p>'
            . '<p>Uw contract verloopt over <strong style="color:#F59E0B;">' . $days . ' dagen</strong>.</p>'
            . '<table style="width:100%;border-collapse:collapse;margin:16px 0;">'
            . '<tr><td style="padding:8px;color:#94A3B8;">Contract</td><td style="padding:8px;font-weight:bold;">' . $c['contract_number'] . '</td></tr>'
            . '<tr><td style="padding:8px;color:#94A3B8;">Type</td><td style="padding:8px;">' . $typeLabel . '</td></tr>'
            . '<tr><td style="padding:8px;color:#94A3B8;">Einddatum</td><td style="padding:8px;font-weight:bold;color:#F59E0B;">' . $c['end_date'] . '</td></tr>'
            . '<tr><td style="padding:8px;color:#94A3B8;">Bedrag</td><td style="padding:8px;">&euro;' . $amount . ' (' . $c['frequency'] . ')</td></tr>'
            . '<tr><td style="padding:8px;color:#94A3B8;">Auto-verlenging</td><td style="padding:8px;">' . $renewal . '</td></tr>'
            . '</table>'
            . '<p>Wilt u uw contract verlengen of wijzigen? Neem gerust contact op.</p>'
            . '</div>'
            . '<div style="background:#1E293B;padding:16px;text-align:center;font-size:12px;color:#64748B;">'
            . \GaragePro\Utils\Html::e($b['name']) . ' &mdash; ' . \GaragePro\Utils\Html::e($b['address']) . '<br>'
            . '<a href="mailto:' . $b['email'] . '" style="color:#94A3B8;">' . $b['email'] . '</a> | ' . $b['tel']
            . '</div></div>';
    }

    private function buildLowStockText(array $items): string
    {
        $lines = "GaragePro — Lage Voorraad Alert\n\n"
            . count($items) . " artikel(en) zitten onder de minimumvoorraad:\n\n";
        foreach ($items as $item) {
            $lines .= "- {$item['part_code']} — {$item['part_name']}: {$item['quantity']} stuks (min: {$item['minimum_quantity']}, tekort: {$item['needed']})\n";
        }
        return $lines;
    }

    private function buildLowStockHtml(array $items): string
    {
        $rows = '';
        foreach ($items as $item) {
            $color = (int)$item['quantity'] === 0 ? '#EF4444' : '#F59E0B';
            $rows .= '<tr>'
                . '<td style="padding:8px;border-bottom:1px solid #334155;">' . \GaragePro\Utils\Html::e($item['part_code']) . '</td>'
                . '<td style="padding:8px;border-bottom:1px solid #334155;">' . \GaragePro\Utils\Html::e($item['part_name']) . '</td>'
                . '<td style="padding:8px;border-bottom:1px solid #334155;text-align:center;color:' . $color . ';font-weight:bold;">' . $item['quantity'] . '</td>'
                . '<td style="padding:8px;border-bottom:1px solid #334155;text-align:center;">' . $item['minimum_quantity'] . '</td>'
                . '<td style="padding:8px;border-bottom:1px solid #334155;text-align:center;color:#F97316;font-weight:bold;">' . $item['needed'] . '</td>'
                . '</tr>';
        }
        $count = count($items);
        return '<div style="font-family:Arial,sans-serif;max-width:700px;margin:0 auto;background:#0F172A;color:#E2E8F0;border-radius:12px;overflow:hidden;">'
            . '<div style="background:linear-gradient(135deg,#1E293B,#334155);padding:24px;text-align:center;">'
            . '<h1 style="margin:0;color:#EF4444;font-size:22px;">Lage Voorraad Alert</h1>'
            . '<p style="margin:8px 0 0;color:#93C5FD;font-size:14px;">' . $count . ' artikel(en) onder minimum</p>'
            . '</div>'
            . '<div style="padding:24px;overflow-x:auto;">'
            . '<table style="width:100%;border-collapse:collapse;">'
            . '<thead><tr style="border-bottom:2px solid #475569;">'
            . '<th style="padding:8px;text-align:left;color:#94A3B8;">Code</th>'
            . '<th style="padding:8px;text-align:left;color:#94A3B8;">Artikel</th>'
            . '<th style="padding:8px;text-align:center;color:#94A3B8;">Voorraad</th>'
            . '<th style="padding:8px;text-align:center;color:#94A3B8;">Minimum</th>'
            . '<th style="padding:8px;text-align:center;color:#94A3B8;">Tekort</th>'
            . '</tr></thead>'
            . '<tbody>' . $rows . '</tbody>'
            . '</table></div>'
            . '<div style="background:#1E293B;padding:16px;text-align:center;font-size:12px;color:#64748B;">'
            . 'GaragePro &mdash; Automatische voorraadcontrole'
            . '</div></div>';
    }
}
