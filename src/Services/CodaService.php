<?php

declare(strict_types=1);

namespace GaragePro\Services;

use GaragePro\Core\Database;
use GaragePro\Utils\SecurityHelper;
use GaragePro\Utils\Vin;

/**
 * CodaService — Business logic voor CODA bankimport
 *
 * Verwerking van Belgische CODA bankafschriften:
 * - Import en opslag van CODA bestanden
 * - Automatische matching via OGM, referentie en bedrag
 * - Chassisnummer alleen als referentie: een exact geldig VIN in
 *   de mededeling matcht alleen bij precies één openstaande
 *   factuur van dat voertuig. CODA is een bankafschrift, geen
 *   voertuigregister; er wordt geen koppeling verzonnen.
 * - Reconciliatie met kasboek
 * - Conform Belgische bewaarplicht (7 jaar)
 */
class CodaService
{
    /** @var string[] bekende coda_settings-sleutels (seed in docker_init) */
    public const SETTINGS_FIELDS = [
        'auto_match_enabled', 'auto_reconcile_threshold',
        'default_account_number', 'retention_years', 'duplicate_check',
        'ogm_match_enabled', 'reference_match_enabled',
        'amount_match_enabled', 'amount_match_days',
    ];

    private CodaParserService $parser;

    public function __construct()
    {
        $this->parser = new CodaParserService();
    }

    // ═══ INSTELLINGEN ═══════════════════════════════════════════════════

    public function getSettings(): array
    {
        $rows = Database::fetchAll('SELECT setting_key, setting_value, description FROM coda_settings ORDER BY id');
        $settings = [];
        foreach ($rows as $row) {
            $settings[$row['setting_key']] = [
                'value' => $row['setting_value'],
                'description' => $row['description'],
            ];
        }
        return $settings;
    }

    public function updateSettings(array $data): array
    {
        foreach ($data as $key => $value) {
            Database::execute(
                'UPDATE coda_settings SET setting_value = ? WHERE setting_key = ?',
                [(string) $value, $key]
            );
        }
        return $this->getSettings();
    }

    private function getSetting(string $key, string $default = ''): string
    {
        $row = Database::fetchOne('SELECT setting_value FROM coda_settings WHERE setting_key = ?', [$key]);
        return $row ? ($row['setting_value'] ?? $default) : $default;
    }

    // ═══ IMPORT ═════════════════════════════════════════════════════════

    public function importFile(string $content, string $filename, int $userId): array
    {
        // Dupplicaatcontrole
        $hash = hash('sha256', $content);
        if ($this->getSetting('duplicate_check', '1') === '1') {
            $existing = Database::fetchOne('SELECT id, filename FROM coda_files WHERE file_hash = ?', [$hash]);
            if ($existing) {
                throw new \RuntimeException("Dit CODA bestand is al geïmporteerd als '{$existing['filename']}' (ID: {$existing['id']})");
            }
        }

        // Valideer CODA formaat
        if (!$this->parser->isValidCodaFile($content)) {
            throw new \InvalidArgumentException('Ongeldig CODA bestandsformaat. Controleer of het een geldig Belgisch CODA v2 bestand is.');
        }

        // Parse het bestand
        $parsed = $this->parser->parse($content);

        if (empty($parsed['statements'])) {
            throw new \InvalidArgumentException('Geen bankafschriften gevonden in het CODA bestand.');
        }

        Database::beginTransaction();

        try {
            // Sla bestand op
            $header = $parsed['header'] ?? [];
            Database::execute(
                'INSERT INTO coda_files (filename, original_content, file_hash, file_size, bank_name, bank_bic, creation_date, uploaded_by, statement_count, status) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
                [
                    $filename,
                    $content,
                    $hash,
                    strlen($content),
                    $header['addressee'] ?? null,
                    $header['bic'] ?? null,
                    $header['creation_date'] ?? null,
                    $userId,
                    count($parsed['statements']),
                    'processing',
                ]
            );
            $fileId = (int) Database::lastInsertId();

            $totalTransactions = 0;
            $totalMatched = 0;

            foreach ($parsed['statements'] as $stmt) {
                $txCount = count($stmt['transactions'] ?? []);

                // Bereken totalen
                $totalDebit = 0.0;
                $totalCredit = 0.0;
                foreach ($stmt['transactions'] ?? [] as $tx) {
                    if ($tx['amount'] < 0) {
                        $totalDebit += abs((float)$tx['amount']);
                    } else {
                        $totalCredit += $tx['amount'];
                    }
                }

                // Check balans
                $calcClosing = ($stmt['opening_balance'] ?? 0) + $totalCredit - $totalDebit;
                $isBalanced = abs($calcClosing - ($stmt['closing_balance'] ?? 0)) < 0.01 ? 1 : 0;

                // Extract IBAN from account_number field
                $accountNumber = $stmt['account_number'] ?? '';
                // CODA sometimes prefixes with structure indicator
                if (preg_match('/[A-Z]{2}\d{2}/', $accountNumber, $m, PREG_OFFSET_CAPTURE)) {
                    $accountNumber = substr($accountNumber, (int) $m[0][1]);
                }
                $accountNumber = preg_replace('/\s+/', '', $accountNumber);

                Database::execute(
                    'INSERT INTO coda_statements (coda_file_id, account_number, account_bic, statement_number, sequence_number, opening_balance, closing_balance, opening_date, closing_date, transaction_count, total_debit, total_credit, is_balanced) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
                    [
                        $fileId,
                        $accountNumber,
                        $header['bic'] ?? null,
                        $stmt['statement_number'] ?? '0',
                        $stmt['sequence_number'] ?? null,
                        $stmt['opening_balance'] ?? 0,
                        $stmt['closing_balance'] ?? 0,
                        $stmt['opening_date'] ?? null,
                        $stmt['closing_date'] ?? null,
                        $txCount,
                        $totalDebit,
                        $totalCredit,
                        $isBalanced,
                    ]
                );
                $stmtId = (int) Database::lastInsertId();

                // Verwerk transacties
                foreach ($stmt['transactions'] ?? [] as $tx) {
                    $txDate = $tx['transaction_date'] ?? $tx['value_date'] ?? $stmt['closing_date'] ?? date('Y-m-d');

                    Database::execute(
                        'INSERT INTO coda_transactions (statement_id, coda_file_id, sequence_number, detail_number, bank_reference, transaction_date, value_date, amount, transaction_type, transaction_family, transaction_code, transaction_category, type_description, counterparty_name, counterparty_account, counterparty_bic, communication, structured_communication, ogm_type, raw_data) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
                        [
                            $stmtId,
                            $fileId,
                            $tx['sequence_number'] ?? '',
                            $tx['detail_number'] ?? '0000',
                            $tx['bank_reference'] ?? null,
                            $txDate,
                            $tx['value_date'] ?? null,
                            $tx['amount'],
                            $tx['transaction_type'] ?? null,
                            $tx['transaction_family'] ?? null,
                            $tx['transaction_code'] ?? null,
                            $tx['transaction_category'] ?? null,
                            $tx['type_description'] ?? null,
                            $tx['counterparty_name'] ?? null,
                            $tx['counterparty_account'] ?? null,
                            $tx['counterparty_bic'] ?? null,
                            trim($tx['communication'] ?? ''),
                            $tx['structured_communication'] ?? null,
                            $tx['ogm_type'] ?? null,
                            json_encode($tx, JSON_UNESCAPED_UNICODE),
                        ]
                    );
                    $txId = (int) Database::lastInsertId();
                    $totalTransactions++;

                    // Auto-matching
                    if ($this->getSetting('auto_match_enabled', '1') === '1') {
                        $matched = $this->autoMatch($txId, $tx, $userId);
                        if ($matched) {
                            $totalMatched++;
                        }
                    }
                }
            }

            // Update bestandsstatus
            Database::execute('UPDATE coda_files SET status = ? WHERE id = ?', ['completed', $fileId]);

            Database::commit();

            return [
                'file_id' => $fileId,
                'filename' => $filename,
                'statements' => count($parsed['statements']),
                'transactions' => $totalTransactions,
                'matched' => $totalMatched,
                'warnings' => $parsed['warnings'] ?? [],
                'message' => "CODA bestand succesvol geïmporteerd: {$totalTransactions} transacties, {$totalMatched} automatisch gematcht.",
            ];
        } catch (\Throwable $e) {
            Database::rollback();
            // Update status met foutmelding
            if (isset($fileId)) {
                try {
                    Database::execute('UPDATE coda_files SET status = ?, error_message = ? WHERE id = ?', ['error', $e->getMessage(), $fileId]);
                } catch (\Throwable $ignore) {
                }
            }
            throw $e;
        }
    }

    // ═══ AUTO-MATCHING ══════════════════════════════════════════════════

    private function autoMatch(int $txId, array $tx, int $userId): bool
    {
        // Alleen inkomende betalingen kunnen een factuur betalen;
        // een uitgaande transactie met dezelfde referentie niet.
        if ((float) ($tx['amount'] ?? 0) <= 0) {
            return false;
        }
        // 1. OGM matching (100% confidence)
        if (!empty($tx['structured_communication']) && $this->getSetting('ogm_match_enabled', '1') === '1') {
            $invoiceId = $this->matchByOGM($tx['structured_communication']);
            if ($invoiceId) {
                $this->setMatch($txId, $invoiceId, 'ogm', 100.0, $userId);
                return true;
            }
        }

        // 2. Referentie matching (95%)
        if (!empty($tx['communication']) && $this->getSetting('reference_match_enabled', '1') === '1') {
            $invoiceId = $this->matchByReference($tx['communication']);
            if ($invoiceId) {
                $this->setMatch($txId, $invoiceId, 'reference', 95.0, $userId);
                return true;
            }
        }

        // 2b. Chassisnummer-referentie (90%): exact geldig VIN in
        // de mededeling + precies één openstaande factuur.
        if (!empty($tx['communication']) && $this->getSetting('reference_match_enabled', '1') === '1') {
            $invoiceId = $this->matchByVinReference($tx['communication']);
            if ($invoiceId) {
                $this->setMatch($txId, $invoiceId, 'reference', 90.0, $userId);
                return true;
            }
        }

        // 3. Bedrag matching (85%)
        if ($tx['amount'] > 0 && $this->getSetting('amount_match_enabled', '1') === '1') {
            $days = (int) $this->getSetting('amount_match_days', '5');
            $date = $tx['value_date'] ?? $tx['transaction_date'] ?? null;
            if ($date) {
                $invoiceId = $this->matchByAmount($tx['amount'], $date, $days);
                if ($invoiceId) {
                    $this->setMatch($txId, $invoiceId, 'amount', 85.0, $userId);
                    return true;
                }
            }
        }

        return false;
    }

    private function matchByOGM(string $ogm): ?int
    {
        // OGM = 10-cijferige factuur-id (zero-padded) + mod97, zie PeppolService::generateOGM
        $clean = preg_replace('/[^0-9]/', '', $ogm) ?? '';
        if (strlen($clean) !== 12) {
            return null;
        }
        $base = substr($clean, 0, 10);
        $mod = (int)$base % 97;
        if ($mod === 0) {
            $mod = 97;
        }
        if ((int)substr($clean, 10, 2) !== $mod) {
            return null;
        }
        $invoice = Database::fetchOne(
            "SELECT id FROM invoices WHERE id = ? AND type = 'factuur' AND payment_status IN ('open', 'verstuurd', 'vervallen', 'deels_betaald') LIMIT 1",
            [(int)$base]
        );
        return $invoice ? (int)$invoice['id'] : null;
    }

    private function matchByReference(string $communication): ?int
    {
        // Zoek factuurnummers in de mededeling (bijv. FAC-2024-0001, F2024001, etc.)
        $patterns = [
            // Canoniek formaat F-2026-0101 + prefix-varianten
            '/\b([A-Z]{1,6}[-\/]\d{4}[-\/]\d{3,6})\b/i',
            '/\b(FAC[-\/]?\d{4}[-\/]?\d{3,6})\b/i',
            '/\b(F\d{4,10})\b/i',
            '/\b(INV[-\/]?\d{4}[-\/]?\d{3,6})\b/i',
            '/\b(\d{4}[-\/]\d{3,6})\b/',
            // Oud formaat yy-id (bv. 26-0101)
            '/\b(\d{2}-\d{4})\b/',
        ];

        foreach ($patterns as $pattern) {
            if (preg_match($pattern, $communication, $matches)) {
                $ref = $matches[1];
                $invoice = Database::fetchOne(
                    "SELECT id FROM invoices WHERE (invoice_number = ? OR invoice_number LIKE ?) AND type = 'factuur' AND payment_status IN ('open', 'verstuurd', 'vervallen', 'deels_betaald') LIMIT 1",
                    [$ref, '%' . SecurityHelper::escapeSqlLike($ref) . '%']
                );
                if ($invoice) {
                    return (int) $invoice['id'];
                }
            }
        }

        return null;
    }

    /** Exact, formaat-geldig chassisnummer in een mededeling. */
    public static function vinFromCommunication(string $communication): ?string
    {
        return Vin::extractFromText($communication);
    }

    /**
     * Alleen matchen als er precies één kandidaat is: een voertuig
     * kan over de jaren meerdere facturen hebben, dus bij meerdere
     * openstaande facturen met hetzelfde VIN wordt er niet gegokt.
     *
     * @param int[] $invoiceIds
     */
    public static function selectUniqueVinInvoice(array $invoiceIds): ?int
    {
        $unique = array_values(array_unique(array_map('intval', $invoiceIds)));
        return count($unique) === 1 ? $unique[0] : null;
    }

    private function matchByVinReference(string $communication): ?int
    {
        $vin = self::vinFromCommunication($communication);
        if ($vin === null) {
            return null;
        }
        $rows = Database::fetchAll(
            "SELECT i.id FROM invoices i
             LEFT JOIN workorders w ON w.id = i.workorder_id
             LEFT JOIN vehicles v ON v.id = w.vehicle_id
             WHERE i.type = 'factuur'
               AND i.payment_status IN ('open', 'verstuurd', 'vervallen', 'deels_betaald')
               AND (UPPER(i.vin) = ? OR UPPER(v.vin) = ?)
             ORDER BY i.id LIMIT 3",
            [$vin, $vin]
        );
        return self::selectUniqueVinInvoice(array_column($rows, 'id'));
    }

    private function matchByAmount(float $amount, string $date, int $dayRange): ?int
    {
        // Zoek facturen met exact hetzelfde bedrag binnen datumbereik
        // Alleen matchen als er precies één kandidaat is (gelijke bedragen
        // willekeurig matchen boekt op de verkeerde factuur); venster rond
        // vervaldatum, niet factuurdatum.
        // Ook deels_betaald: match op het openstaande restbedrag
        // (totaal min al geboekte CODA-betalingen), niet alleen totaal.
        $rows = Database::fetchAll(
            "SELECT i.id FROM invoices i
             WHERE i.type = 'factuur'
               AND i.payment_status IN ('verstuurd', 'vervallen', 'open', 'deels_betaald')
               AND ABS(i.total - COALESCE((
                     SELECT SUM(ct.amount) FROM coda_transactions ct
                     WHERE ct.matched_invoice_id = i.id AND ct.is_reconciled = 1 AND ct.amount > 0
                   ), 0) - ?) < 0.01
               AND i.due_date BETWEEN DATE_SUB(?, INTERVAL ? DAY) AND DATE_ADD(?, INTERVAL ? DAY)
             ORDER BY i.due_date LIMIT 2",
            [$amount, $date, $dayRange, $date, $dayRange]
        );
        return count($rows) === 1 ? (int) $rows[0]['id'] : null;
    }

    private function setMatch(int $txId, int $invoiceId, string $type, float $confidence, int $userId): void
    {
        Database::execute(
            'UPDATE coda_transactions SET matched_invoice_id = ?, match_type = ?, match_confidence = ?, matched_at = NOW(), matched_by = ? WHERE id = ?',
            [$invoiceId, $type, $confidence, $userId, $txId]
        );

        // Auto-reconcile bij 100% match
        $threshold = (float) $this->getSetting('auto_reconcile_threshold', '100');
        if ($confidence >= $threshold) {
            $this->reconcileTransaction($txId, $userId);
        }
    }

    // ═══ HANDMATIGE MATCHING ════════════════════════════════════════════

    public function manualMatch(int $txId, int $invoiceId, int $userId): array
    {
        $tx = Database::fetchOne(
            'SELECT id, amount, matched_invoice_id, is_reconciled FROM coda_transactions WHERE id = ?',
            [$txId]
        );
        if (!$tx) {
            throw new \RuntimeException('Transactie niet gevonden');
        }

        $invoice = Database::fetchOne(
            'SELECT id, invoice_number, total, type, payment_status FROM invoices WHERE id = ?',
            [$invoiceId]
        );
        if (!$invoice) {
            throw new \RuntimeException('Factuur niet gevonden');
        }
        if (($invoice['type'] ?? '') !== 'factuur' || ($invoice['payment_status'] ?? '') === 'geannuleerd') {
            throw new \RuntimeException('Alleen een actieve factuur kan gematcht worden');
        }

        $amountOk = abs(abs((float)$tx['amount']) - (float)$invoice['total']) < 0.01;
        // Rematch van een al geboekte transactie: eerst ontboeken (met
        // tegenboeking + status-herberekening van de oude factuur),
        // anders blijft de oude factuur betaald en wordt de nieuwe nooit
        // bijgewerkt (reconcile is idempotent op is_reconciled).
        $ownTx = !Database::inTransaction();
        if ($ownTx) {
            Database::beginTransaction();
        }
        try {
            if (
                (int) ($tx['is_reconciled'] ?? 0) === 1
                && (int) ($tx['matched_invoice_id'] ?? 0) !== $invoiceId
            ) {
                $this->unreconcileTransaction($txId);
            }
            $this->setMatch($txId, $invoiceId, 'manual', $amountOk ? 100.0 : 50.0, $userId);
            if ($ownTx) {
                Database::commit();
            }
        } catch (\Throwable $e) {
            if ($ownTx) {
                Database::rollback();
            }
            throw $e;
        }

        return [
            'transaction_id' => $txId,
            'invoice_id' => $invoiceId,
            'invoice_number' => $invoice['invoice_number'],
            'match_type' => 'manual',
            'confidence' => $amountOk ? 100.0 : 50.0,
        ];
    }

    public function unmatch(int $txId): void
    {
        $tx = null; // onder lock herlezen in de transactie
        // Ontboeken (incl. factuurstatus herberekenen) + match wissen in
        // één transactie: nooit een gewiste match met betaalde factuur.
        $ownTx = !Database::inTransaction();
        if ($ownTx) {
            Database::beginTransaction();
        }
        try {
            $tx = Database::fetchOne(
                'SELECT is_reconciled FROM coda_transactions WHERE id = ? FOR UPDATE',
                [$txId]
            );
            if ($tx && (int)$tx['is_reconciled'] === 1) {
                $this->unreconcileTransaction($txId);
            }
            Database::execute(
                'UPDATE coda_transactions SET matched_invoice_id = NULL, match_type = ?, match_confidence = NULL, matched_at = NULL, matched_by = NULL WHERE id = ?',
                ['none', $txId]
            );
            if ($ownTx) {
                Database::commit();
            }
        } catch (\Throwable $e) {
            if ($ownTx) {
                Database::rollback();
            }
            throw $e;
        }
    }

    // ═══ RECONCILIATIE ══════════════════════════════════════════════════

    public function reconcileTransaction(int $txId, int $userId): void
    {
        $tx = Database::fetchOne(
            'SELECT ct.*, cs.account_number FROM coda_transactions ct JOIN coda_statements cs ON ct.statement_id = cs.id WHERE ct.id = ?',
            [$txId]
        );
        if (!$tx) {
            throw new \RuntimeException('Transactie niet gevonden');
        }
        if ((int)($tx['is_reconciled'] ?? 0) === 1) {
            return; // idempotent: al geboekt
        }

        // Tx-aware: tijdens CODA-import loopt er al een transactie; een
        // geneste beginTransaction() crasht dan (PDO) en rolt de import terug.
        $ownTx = !Database::inTransaction();
        if ($ownTx) {
            Database::beginTransaction();
        }
        try {
            // Claim eerst atomair, daarna pas boeken
            $claim = Database::execute(
                'UPDATE coda_transactions SET is_reconciled = 1, reconciled_at = NOW(), reconciled_by = ? WHERE id = ? AND is_reconciled = 0',
                [$userId, $txId]
            );
            if ($claim->rowCount() === 0) {
                if ($ownTx) {
                    Database::rollback();
                }
                return;
            }
            // Dubbelboeking voorkomen: stond de betaling al handmatig in
            // het kasboek (factuur handmatig op betaald gezet), dan wordt
            // die boeking aan deze transactie gekoppeld i.p.v. een tweede
            // bank_import-boeking voor hetzelfde geld te maken.
            $entryId = $this->findManualCashbookEntry($tx) ?? $this->createCashbookEntry($tx);
            Database::execute(
                'UPDATE coda_transactions SET cashbook_entry_id = ? WHERE id = ?',
                [$entryId, $txId]
            );
            // Factuurstatus binnen dezelfde transactie herberekenen
            if (!empty($tx['matched_invoice_id'])) {
                $this->recalculateInvoicePaymentStatus((int) $tx['matched_invoice_id']);
            }
            if ($ownTx) {
                Database::commit();
            }
        } catch (\Throwable $e) {
            if ($ownTx) {
                Database::rollback();
            }
            throw $e;
        }
    }

    public function unreconcileTransaction(int $txId): void
    {
        $tx = Database::fetchOne(
            'SELECT ct.*, cs.account_number FROM coda_transactions ct JOIN coda_statements cs ON ct.statement_id = cs.id WHERE ct.id = ?',
            [$txId]
        );
        if (!$tx || (int)($tx['is_reconciled'] ?? 0) !== 1) {
            return;
        }
        // Kasboek is immutable (trigger): tegenboeking i.p.v. DELETE.
        // Uitzondering: was de gekoppelde boeking de handmatige
        // factuurbetaling (zie findManualCashbookEntry), dan blijft die
        // staan — alleen de koppeling verdwijnt. De handmatige betaling
        // is immers nog steeds ontvangen; een tegenboeking zou hem
        // ten onrechte wegstrepen.
        $linked = !empty($tx['cashbook_entry_id'])
            ? Database::fetchOne(
                'SELECT category FROM cashbook_entries WHERE id = ?',
                [(int) $tx['cashbook_entry_id']]
            )
            : null;
        $manualLinked = ($linked['category'] ?? null) === 'factuur_betaling';
        $reverse = $tx;
        $reverse['amount'] = -1 * (float)$tx['amount'];
        $reverse['communication'] = 'Tegenboeking reconciliatie #' . $txId;
        $ownTx = !Database::inTransaction();
        if ($ownTx) {
            Database::beginTransaction();
        }
        try {
            // Atomair claimen vóór tegenboeking: parallel ontboeken
            // maakt geen tweede tegenboeking.
            $claim = Database::execute(
                'UPDATE coda_transactions SET is_reconciled = 0, reconciled_at = NULL, reconciled_by = NULL, cashbook_entry_id = NULL WHERE id = ? AND is_reconciled = 1',
                [$txId]
            );
            if ($claim->rowCount() === 0) {
                if ($ownTx) {
                    Database::rollback();
                }
                return;
            }
            if (!$manualLinked) {
                $this->createCashbookEntry($reverse);
            }
            if (!empty($tx['matched_invoice_id'])) {
                // Na het ontboeken telt deze transactie niet meer mee in
                // de som: status + paid_date draaien mee terug.
                $this->recalculateInvoicePaymentStatus((int)$tx['matched_invoice_id']);
            }
            if ($ownTx) {
                Database::commit();
            }
        } catch (\Throwable $e) {
            if ($ownTx) {
                Database::rollback();
            }
            throw $e;
        }
    }

    /**
     * Kies de handmatige kasboekboeking die deze CODA-betaling al
     * vertegenwoordigt, of null als die er niet (eenduidig) is.
     *
     * Alleen een exacte bedragmatch telt: een handmatige boeking van het
     * volledige factuurbedrag en een CODA-deelbetaling zijn niet
     * aantoonbaar hetzelfde geld, dus die wordt gewoon apart geboekt.
     * Een boeking die al aan een andere CODA-transactie hangt, of die
     * netto is tegengeboekt (in - uit < bedrag), telt niet mee — zo kan
     * één handmatige boeking nooit twee banktransacties afdekken.
     *
     * @param array<int, array<string, mixed>> $entries boekingen van deze factuur
     * @param int[] $linkedEntryIds kasboek-ids die al aan een CODA-tx hangen
     */
    public static function selectManualCashbookEntry(array $entries, float $txAmount, array $linkedEntryIds): ?int
    {
        if ($txAmount <= 0) {
            return null;
        }
        $net = 0.0;
        foreach ($entries as $entry) {
            if (!empty($entry['deleted_at']) || ($entry['category'] ?? null) !== 'factuur_betaling') {
                continue;
            }
            $net += (($entry['type'] ?? '') === 'uit' ? -1 : 1) * (float) ($entry['amount'] ?? 0);
        }
        if ($net < $txAmount - 0.01) {
            return null;
        }
        foreach ($entries as $entry) {
            if (
                ($entry['type'] ?? '') === 'in'
                && ($entry['category'] ?? null) === 'factuur_betaling'
                && empty($entry['deleted_at'])
                && abs((float) ($entry['amount'] ?? 0) - $txAmount) < 0.01
                && !in_array((int) $entry['id'], $linkedEntryIds, true)
            ) {
                return (int) $entry['id'];
            }
        }
        return null;
    }

    /**
     * Restbedrag dat nog geboekt moet worden om een factuur volledig
     * betaald te boeken, gegeven wat al geboekt is (handmatig + CODA).
     * Nooit negatief: overbetaling boekt niets extra.
     */
    public static function remainingBookingAmount(float $invoiceTotal, float $alreadyBooked): float
    {
        return max(0.0, round($invoiceTotal - $alreadyBooked, 2));
    }

    /** @param array<string, mixed> $tx */
    private function findManualCashbookEntry(array $tx): ?int
    {
        if (empty($tx['matched_invoice_id']) || (float) $tx['amount'] <= 0) {
            return null;
        }
        $invoice = Database::fetchOne(
            'SELECT invoice_number FROM invoices WHERE id = ?',
            [(int) $tx['matched_invoice_id']]
        );
        if (!$invoice || empty($invoice['invoice_number'])) {
            return null;
        }
        $entries = Database::fetchAll(
            "SELECT id, type, amount, category, deleted_at FROM cashbook_entries
             WHERE reference = ? AND category = 'factuur_betaling' AND deleted_at IS NULL
             ORDER BY id",
            [(string) $invoice['invoice_number']]
        );
        if ($entries === []) {
            return null;
        }
        $ids = array_map(static fn(array $e): int => (int) $e['id'], $entries);
        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $linked = Database::fetchAll(
            "SELECT cashbook_entry_id FROM coda_transactions
             WHERE cashbook_entry_id IN ({$placeholders}) AND id <> ?",
            [...$ids, (int) $tx['id']]
        );
        $linkedIds = array_map(static fn(array $r): int => (int) $r['cashbook_entry_id'], $linked);
        return self::selectManualCashbookEntry($entries, (float) $tx['amount'], $linkedIds);
    }

    private function createCashbookEntry(array $tx): int
    {
        $description = 'CODA: ';
        if (!empty($tx['counterparty_name'])) {
            $description .= $tx['counterparty_name'];
        }
        if (!empty($tx['communication'])) {
            $description .= ' - ' . substr(trim($tx['communication']), 0, 100);
        }

        $type = (float)$tx['amount'] >= 0 ? 'in' : 'uit';

        Database::execute(
            'INSERT INTO cashbook_entries (date, description, amount, type, category, payment_method, reference, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, NOW())',
            [
                $tx['transaction_date'],
                $description,
                abs((float)$tx['amount']),
                $type,
                'bank_import',
                'bank',
                $tx['bank_reference'] ?? null,
            ]
        );

        return (int) Database::lastInsertId();
    }

    /**
     * Pure statusafleiding uit het totaal ontvangen bedrag.
     * Betaald alleen bij (vrijwel) volledige betaling; deels bij een
     * deelbetaling; bij nul ontvangen draait een eerder betaald/deels
     * terug naar verstuurd/open (of vervallen als de termijn verstreken
     * is). Concept/open/verstuurd/geannuleerd zonder betaling blijven.
     */
    public static function computePaymentStatus(
        float $invoiceTotal,
        float $totalPaid,
        string $currentStatus,
        ?string $sentDate,
        ?string $dueDate,
        ?string $today = null
    ): string {
        if ($currentStatus === 'geannuleerd') {
            return $currentStatus;
        }
        if ($invoiceTotal > 0 && $totalPaid >= $invoiceTotal - 0.01) {
            return 'betaald';
        }
        if ($totalPaid > 0.005) {
            return 'deels_betaald';
        }
        if (in_array($currentStatus, ['betaald', 'deels_betaald', 'vervallen'], true)) {
            $today ??= date('Y-m-d');
            if ($sentDate !== null && $sentDate !== '' && $dueDate !== null && $dueDate !== '' && $dueDate < $today) {
                return 'vervallen';
            }
            return ($sentDate !== null && $sentDate !== '') ? 'verstuurd' : 'open';
        }
        return $currentStatus;
    }

    /**
     * Herbereken factuurstatus + paid_date uit de som van ontvangen
     * betalingen: geboekte CODA-transacties plus handmatige
     * kasboekboekingen voor deze factuur die niet aan een CODA-tx
     * hangen (een gekoppelde handmatige boeking telt al via de CODA-som;
     * dubbel tellen zou een deelbetaling als volledig laten lijken).
     * Zo draait het ontkoppelen van een CODA-match een handmatig
     * betaalde factuur niet terug naar open. Draait mee in de
     * transactie van de caller (reconcile/unreconcile), zodat boeking
     * en status atomair zijn. paid_date = laatste CODA-betaaldatum bij
     * volledig betaald (anders de bestaande), anders NULL.
     */
    private function recalculateInvoicePaymentStatus(int $invoiceId): void
    {
        $invoice = Database::fetchOne(
            'SELECT id, invoice_number, total, payment_status, sent_date, due_date, paid_date
             FROM invoices WHERE id = ?',
            [$invoiceId]
        );
        if (!$invoice || ($invoice['payment_status'] ?? '') === 'geannuleerd') {
            return;
        }

        $paid = Database::fetchOne(
            'SELECT COALESCE(SUM(amount), 0) AS total_paid, MAX(transaction_date) AS last_paid_date
             FROM coda_transactions
             WHERE matched_invoice_id = ? AND is_reconciled = 1 AND amount > 0',
            [$invoiceId]
        );
        $totalPaid = (float) ($paid['total_paid'] ?? 0);
        if (!empty($invoice['invoice_number'])) {
            $manual = Database::fetchOne(
                "SELECT COALESCE(SUM(CASE WHEN type = 'uit' THEN -amount ELSE amount END), 0) AS net
                 FROM cashbook_entries
                 WHERE reference = ? AND category = 'factuur_betaling' AND deleted_at IS NULL
                   AND id NOT IN (
                       SELECT cashbook_entry_id FROM coda_transactions
                       WHERE cashbook_entry_id IS NOT NULL AND is_reconciled = 1
                   )",
                [(string) $invoice['invoice_number']]
            );
            $totalPaid += max(0.0, (float) ($manual['net'] ?? 0));
        }

        $status = self::computePaymentStatus(
            (float) $invoice['total'],
            $totalPaid,
            (string) $invoice['payment_status'],
            $invoice['sent_date'] ?? null,
            $invoice['due_date'] ?? null
        );
        $paidDate = $status === 'betaald'
            ? (($paid['last_paid_date'] ?? null) ?: ($invoice['paid_date'] ?? null) ?: date('Y-m-d'))
            : null;

        // GP-039: een conceptfactuur die via CODA betaald/deels
        // betaald wordt, is daarmee uitgegeven — issued_at/hash/
        // referentie via de gedeelde service, niet alleen status.
        if (($invoice['payment_status'] ?? '') === 'concept' && $status !== 'concept') {
            InvoiceService::issueInvoice($invoiceId, $status);
        }

        Database::execute(
            'UPDATE invoices SET payment_status = ?, paid_date = ? WHERE id = ?',
            [$status, $paidDate, $invoiceId]
        );
    }

    // ═══ BESTANDEN ══════════════════════════════════════════════════════

    public function getFiles(int $page = 1, int $perPage = 20): array
    {
        $page = min(max(1, $page), 1000000);
        $perPage = min(max(1, $perPage), 100);
        $offset = ($page - 1) * $perPage;
        $total = Database::fetchOne('SELECT COUNT(*) as cnt FROM coda_files');
        $files = Database::fetchAll(
            'SELECT id, filename, file_size, bank_name, bank_bic, creation_date, upload_date, statement_count, status, error_message, created_at FROM coda_files ORDER BY upload_date DESC LIMIT ? OFFSET ?',
            [$perPage, $offset]
        );

        return [
            'data' => $files,
            'pagination' => [
                'page' => $page,
                'per_page' => $perPage,
                'total' => (int) ($total['cnt'] ?? 0),
                'total_pages' => (int) ceil(($total['cnt'] ?? 0) / $perPage),
            ],
        ];
    }

    public function getFileDetail(int $id): ?array
    {
        $file = Database::fetchOne('SELECT id, filename, file_size, bank_name, bank_bic, creation_date, upload_date, statement_count, status, error_message, created_at FROM coda_files WHERE id = ?', [$id]);
        if (!$file) {
            return null;
        }

        $file['statements'] = Database::fetchAll(
            'SELECT * FROM coda_statements WHERE coda_file_id = ? ORDER BY id',
            [$id]
        );

        foreach ($file['statements'] as &$stmt) {
            $stmt['transactions'] = Database::fetchAll(
                'SELECT * FROM coda_transactions WHERE statement_id = ? ORDER BY sequence_number',
                [$stmt['id']]
            );
        }

        return $file;
    }

    public function getOriginalFile(int $id): ?array
    {
        return Database::fetchOne('SELECT filename, original_content FROM coda_files WHERE id = ?', [$id]);
    }

    public function deleteFile(int $id): void
    {
        $file = Database::fetchOne('SELECT id FROM coda_files WHERE id = ?', [$id]);
        if (!$file) {
            throw new \RuntimeException('CODA bestand niet gevonden');
        }

        // Kasboekboekingen blijven staan (immutable); eerst ontkoppelen via
        // unreconcile (herberekent ook de factuurstatussen), alles atomair.
        $ownTx = !Database::inTransaction();
        if ($ownTx) {
            Database::beginTransaction();
        }
        try {
            $reconciled = Database::fetchAll(
                'SELECT id FROM coda_transactions WHERE coda_file_id = ? AND is_reconciled = 1',
                [$id]
            );
            foreach ($reconciled as $row) {
                $this->unreconcileTransaction((int)$row['id']);
            }
            Database::execute('DELETE FROM coda_files WHERE id = ?', [$id]);
            if ($ownTx) {
                Database::commit();
            }
        } catch (\Throwable $e) {
            if ($ownTx) {
                Database::rollback();
            }
            throw $e;
        }
    }

    // ═══ TRANSACTIES ════════════════════════════════════════════════════

    public function getTransactions(int $statementId, int $page = 1, int $perPage = 50): array
    {
        $page = min(max(1, $page), 1000000);
        $perPage = min(max(1, $perPage), 100);
        $offset = ($page - 1) * $perPage;
        $total = Database::fetchOne('SELECT COUNT(*) as cnt FROM coda_transactions WHERE statement_id = ?', [$statementId]);

        $txs = Database::fetchAll(
            'SELECT ct.*, cs.account_number FROM coda_transactions ct JOIN coda_statements cs ON ct.statement_id = cs.id WHERE ct.statement_id = ? ORDER BY ct.sequence_number LIMIT ? OFFSET ?',
            [$statementId, $perPage, $offset]
        );

        return [
            'data' => $txs,
            'pagination' => [
                'page' => $page,
                'per_page' => $perPage,
                'total' => (int) ($total['cnt'] ?? 0),
                'total_pages' => (int) ceil(($total['cnt'] ?? 0) / $perPage),
            ],
        ];
    }

    public function searchTransactions(array $filters, int $page = 1, int $perPage = 50): array
    {
        $where = [];
        $params = [];

        if (!empty($filters['date_from'])) {
            $where[] = 'ct.transaction_date >= ?';
            $params[] = $filters['date_from'];
        }
        if (!empty($filters['date_to'])) {
            $where[] = 'ct.transaction_date <= ?';
            $params[] = $filters['date_to'];
        }
        if (isset($filters['reconciled'])) {
            $where[] = 'ct.is_reconciled = ?';
            $params[] = (int) $filters['reconciled'];
        }
        if (!empty($filters['match_type'])) {
            $where[] = 'ct.match_type = ?';
            $params[] = $filters['match_type'];
        }
        if (!empty($filters['search'])) {
            $where[] = '(ct.counterparty_name LIKE ? OR ct.communication LIKE ? OR ct.structured_communication LIKE ? OR ct.counterparty_account LIKE ?)';
            $s = '%' . SecurityHelper::escapeSqlLike($filters['search']) . '%';
            $params = array_merge($params, [$s, $s, $s, $s]);
        }
        if (!empty($filters['min_amount'])) {
            $where[] = 'ABS(ct.amount) >= ?';
            $params[] = (float) $filters['min_amount'];
        }
        if (!empty($filters['max_amount'])) {
            $where[] = 'ABS(ct.amount) <= ?';
            $params[] = (float) $filters['max_amount'];
        }

        $whereClause = $where ? 'WHERE ' . implode(' AND ', $where) : '';
        $page = min(max(1, $page), 1000000);
        $perPage = min(max(1, $perPage), 100);
        $offset = ($page - 1) * $perPage;

        $countParams = $params;
        $total = Database::fetchOne(
            "SELECT COUNT(*) as cnt FROM coda_transactions ct JOIN coda_statements cs ON ct.statement_id = cs.id {$whereClause}",
            $countParams
        );

        $params[] = $perPage;
        $params[] = $offset;
        $txs = Database::fetchAll(
            "SELECT ct.*, cs.account_number, cf.filename FROM coda_transactions ct JOIN coda_statements cs ON ct.statement_id = cs.id JOIN coda_files cf ON ct.coda_file_id = cf.id {$whereClause} ORDER BY ct.transaction_date DESC, ct.id DESC LIMIT ? OFFSET ?",
            $params
        );

        return [
            'data' => $txs,
            'pagination' => [
                'page' => $page,
                'per_page' => $perPage,
                'total' => (int) ($total['cnt'] ?? 0),
                'total_pages' => (int) ceil(($total['cnt'] ?? 0) / $perPage),
            ],
        ];
    }

    public function getUnreconciled(): array
    {
        return Database::fetchAll('SELECT * FROM v_coda_unreconciled LIMIT 200');
    }

    // ═══ STATISTIEKEN ══════════════════════════════════════════════════

    public function getStats(): array
    {
        $stats = [];

        $stats['files'] = Database::fetchOne('SELECT COUNT(*) as total, COALESCE(SUM(statement_count), 0) as statements FROM coda_files WHERE status = ?', ['completed']);

        $txStats = Database::fetchOne("SELECT COUNT(*) as total, SUM(CASE WHEN is_reconciled = 1 THEN 1 ELSE 0 END) as reconciled, SUM(CASE WHEN match_type != 'none' THEN 1 ELSE 0 END) as matched, SUM(CASE WHEN amount > 0 THEN amount ELSE 0 END) as total_credit, SUM(CASE WHEN amount < 0 THEN ABS(amount) ELSE 0 END) as total_debit FROM coda_transactions");
        $stats['transactions'] = $txStats;

        $matchStats = Database::fetchAll("SELECT match_type, COUNT(*) as count FROM coda_transactions WHERE match_type != 'none' GROUP BY match_type");
        $stats['match_breakdown'] = $matchStats;

        $recent = Database::fetchAll('SELECT id, filename, upload_date, statement_count, status FROM coda_files ORDER BY upload_date DESC LIMIT 5');
        $stats['recent_files'] = $recent;

        return $stats;
    }
}
