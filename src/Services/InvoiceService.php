<?php

declare(strict_types=1);

namespace GaragePro\Services;

use GaragePro\Core\Database;
use GaragePro\Core\Service;
use GaragePro\Exceptions\ResourceNotFoundException;
use GaragePro\Exceptions\ValidationException;

class InvoiceService extends Service
{
    public function listWithRelations(int $page, int $perPage, array $filters = [], bool $all = false): array
    {
        [$whereSql, $params] = $this->buildWhere($filters);

        $countSql = "SELECT COUNT(*) AS total
                     FROM invoices i
                     LEFT JOIN customers c ON c.id = i.customer_id
                     LEFT JOIN workorders w ON w.id = i.workorder_id
                     {$whereSql}";
        $count = Database::fetchOne($countSql, $params);
        $total = (int) ($count['total'] ?? 0);

        if ($all) {
            // ?all=1 is gecapt op 1000 rijen, geen ongelimiteerde dump
            $limitSql = ' LIMIT 1000';
        } else {
            $offset = ($page - 1) * $perPage;
            $limitSql = " LIMIT {$perPage} OFFSET {$offset}";
        }

        $sql = "SELECT
                    i.*, 
                    c.name AS customer_name_join,
                    c.email AS customer_email,
                    c.phone AS customer_phone,
                    w.workorder_number,
                    w.status AS workorder_status
                FROM invoices i
                LEFT JOIN customers c ON c.id = i.customer_id
                LEFT JOIN workorders w ON w.id = i.workorder_id
                {$whereSql}
                ORDER BY i.id DESC{$limitSql}";

        $items = Database::fetchAll($sql, $params);
        $items = array_map(fn(array $row): array => $this->hydrateRelations($row), $items);

        return [
            'items' => $items,
            'total' => $total,
            'page' => $page,
            'per_page' => $all ? max(min($total, 1000), 1) : $perPage,
            'pages' => $all ? 1 : ($total > 0 ? (int) ceil($total / $perPage) : 0),
            'truncated' => $all && $total > 1000,
        ];
    }

    public function findByIdWithRelations(int $id): ?array
    {
        $sql = "SELECT
                    i.*,
                    c.name AS customer_name_join,
                    c.email AS customer_email,
                    c.phone AS customer_phone,
                    w.workorder_number,
                    w.status AS workorder_status
                FROM invoices i
                LEFT JOIN customers c ON c.id = i.customer_id
                LEFT JOIN workorders w ON w.id = i.workorder_id
                WHERE i.id = ?
                LIMIT 1";

        $item = Database::fetchOne($sql, [$id]);
        if (!$item) {
            return null;
        }

        return $this->hydrateRelations($item);
    }

    private function buildWhere(array $filters): array
    {
        $allowedFilters = ['type', 'payment_status', 'customer_id', 'tracked_status'];
        $where = [];
        $params = [];

        foreach ($filters as $col => $value) {
            if ($col === 'search') {
                $needle = '%' . $value . '%';
                $where[] = '(CAST(i.id AS CHAR) LIKE ? OR i.invoice_number LIKE ? OR CAST(i.customer_id AS CHAR) LIKE ? OR CAST(i.workorder_id AS CHAR) LIKE ? OR i.notes LIKE ? OR c.name LIKE ? OR w.workorder_number LIKE ?)';
                $params[] = $needle;
                $params[] = $needle;
                $params[] = $needle;
                $params[] = $needle;
                $params[] = $needle;
                $params[] = $needle;
                $params[] = $needle;
                $params[] = $needle;
                continue;
            }

            if (!in_array($col, $allowedFilters, true)) {
                continue;
            }

            $where[] = "i.{$col} = ?";
            $params[] = $value;
        }

        $whereSql = empty($where) ? '' : ' WHERE ' . implode(' AND ', $where);
        return [$whereSql, $params];
    }

    private function hydrateRelations(array $row): array
    {
        $name = trim((string) ($row['customer_name'] ?? ''));
        if ($name === '') {
            $row['customer_name'] = (string) ($row['customer_name_join'] ?? '');
        }

        return $row;
    }

    /**
     * @return array{invoice: array<string, mixed>, lines: array<int, array<string, mixed>>}
     */
    public function createFromWorkOrder(int $workorderId): array
    {
        $db = Database::getInstance();
        // Transactie + rij-lock op het werkorder vanaf het begin:
        // twee gelijktijdige requests serialiseren hier, de tweede
        // ziet daarna de bestaande factuur (en de unique constraint
        // uit v44 vangt de rest af).
        $db->beginTransaction();
        try {
            $lock = $db->getAttribute(\PDO::ATTR_DRIVER_NAME) === 'mysql' ? ' FOR UPDATE' : '';
            $stmt = $db->prepare('SELECT * FROM workorders WHERE id = ? LIMIT 1' . $lock);
            $stmt->execute([$workorderId]);
            $workorder = $stmt->fetch(\PDO::FETCH_ASSOC);

            if (!$workorder) {
                throw new ResourceNotFoundException('Werkorder niet gevonden');
            }
            // GP-083: factureren alleen vanuit COMPLETED (of
            // DELIVERED als de auto al mee is vóór facturatie,
            // GP-082) — nooit vanuit OPEN/GEANNULEERD e.d.
            if (!in_array($workorder['status'] ?? '', ['COMPLETED', 'DELIVERED'], true)) {
                throw new ValidationException(
                    'Alleen een afgerond werkorder (COMPLETED) kan gefactureerd worden; '
                    . 'huidige status: ' . (string) ($workorder['status'] ?? 'onbekend')
                );
            }
            $stmt = $db->prepare(
                "SELECT COUNT(*) FROM invoices WHERE workorder_id = ?
             AND COALESCE(type, 'factuur') = 'factuur'
             AND COALESCE(payment_status, 'concept') <> 'geannuleerd'
             AND deleted_at IS NULL"
            );
            $stmt->execute([$workorderId]);
            if ((int) $stmt->fetchColumn() > 0) {
                throw new ValidationException('Dit werkorder is al gefactureerd');
            }

            $stmt = $db->prepare('SELECT * FROM workorder_lines WHERE workorder_id = ? ORDER BY id');
            $stmt->execute([$workorderId]);
            $workorderLines = $stmt->fetchAll(\PDO::FETCH_ASSOC);

        // L9: arbeid uit tijdregistratie als er geen arbeidslijn is
            $hasLabor = false;
            foreach ($workorderLines as $l) {
                if (($l['type'] ?? '') === 'arbeid') {
                    $hasLabor = true;
                }
            }
            if (!$hasLabor) {
                $stmt = $db->prepare(
                    "SELECT COALESCE(SUM(total_hours),0) FROM time_entries WHERE workorder_id = ? AND status = 'afgerond'"
                );
                $stmt->execute([$workorderId]);
                $hours = round((float)$stmt->fetchColumn(), 2);
                if ($hours > 0) {
                    $workorderLines[] = [
                        'description' => 'Arbeid (' . $hours . 'u)',
                        'quantity' => $hours,
                        // Tarief + BTW uit de instellingen, niet hardcoded.
                        'unit_price' => CompanySettings::laborRate(),
                        'vat_percentage' => CompanySettings::vatRate(),
                        'type' => 'arbeid',
                    ];
                }
            }

            if (empty($workorderLines)) {
                throw new ValidationException('Werkorder heeft geen lijnen om te factureren');
            }

            $totals = CompanySettings::totalsFromLines($workorderLines);
            $subtotal = $totals['subtotal'];
            $vatTotal = $totals['vat_amount'];

        // GP-006: concept krijgt alleen een concept-aanduiding;
        // definitief nummer + OGM volgen pas bij uitgifte, zodat
        // verwijderen van dit concept geen gat laat.
            $invoiceNumber = 'TMP-' . bin2hex(random_bytes(8));
            $today = date('Y-m-d');
            $dueDate = date('Y-m-d', (int) strtotime('+' . CompanySettings::paymentDays() . ' days'));

            try {
                // Chassisnummer van het werkorder-voertuig mee op de
                // factuur (vermelding legal/PDF/UBL, verkoopidentificatie).
                $vehicleVin = null;
                if (!empty($workorder['vehicle_id'])) {
                    $vinStmt = $db->prepare('SELECT vin FROM vehicles WHERE id = ?');
                    $vinStmt->execute([(int) $workorder['vehicle_id']]);
                    $vehicleVin = $vinStmt->fetchColumn() ?: null;
                }
                $stmt = $db->prepare('
                INSERT INTO invoices
                    (invoice_number, type, customer_id, workorder_id,
                     subtotal, vat_amount, total, payment_status,
                     issue_date, due_date, vin, created_at, updated_at)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW(), NOW())
            ');

                $stmt->execute([
                    $invoiceNumber,
                    'factuur',
                    $workorder['customer_id'],
                    $workorderId,
                    round($subtotal, 2),
                    round($vatTotal, 2),
                    round($subtotal + $vatTotal, 2),
                    'concept',
                    $today,
                    $dueDate,
                    $vehicleVin,
                ]);

                $invoiceId = (int) $db->lastInsertId();

                $invoiceNumber = CompanySettings::conceptNumber($invoiceId);
                $db->prepare(
                    'UPDATE invoices SET invoice_number = ?, structured_reference = NULL WHERE id = ?'
                )->execute([$invoiceNumber, $invoiceId]);

                $insertLine = $db->prepare('
                INSERT INTO invoice_lines
                    (invoice_id, description, quantity, unit_price, vat_percentage, created_at)
                VALUES (?, ?, ?, ?, ?, NOW())
            ');

                foreach ($workorderLines as $line) {
                    $insertLine->execute([
                        $invoiceId,
                        $line['description'],
                        $line['quantity'],
                        $line['unit_price'],
                        $line['vat_percentage'] ?? CompanySettings::vatRate(),
                    ]);
                }

                self::markWorkorderInvoiced($workorderId);

                $db->commit();
            } catch (\GaragePro\Exceptions\DatabaseException | \PDOException $e) {
                $db->rollBack();
                $sqlState = $e instanceof \GaragePro\Exceptions\DatabaseException
                    ? $e->sqlState()
                    : (string) $e->getCode();
                if (in_array($sqlState, ['23000', '45000'], true)) {
                    throw new ValidationException('Dit werkorder is al gefactureerd');
                }
                throw $e;
            } catch (\Throwable $e) {
                $db->rollBack();
                throw $e;
            }
        } catch (\Throwable $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            throw $e;
        }

        $stmt = $db->prepare('SELECT * FROM invoices WHERE id = ? LIMIT 1');
        $stmt->execute([$invoiceId]);
        $invoice = $stmt->fetch(\PDO::FETCH_ASSOC) ?: [];

        $stmt = $db->prepare('SELECT * FROM invoice_lines WHERE invoice_id = ? ORDER BY id');
        $stmt->execute([$invoiceId]);
        $lines = $stmt->fetchAll(\PDO::FETCH_ASSOC);

        return [
            'invoice' => $invoice,
            'lines' => $lines,
        ];
    }


    /**
     * GP-039: één uitgiftepad voor alle routes (status-update, mail,
     * CODA, betaalpaden). Vóór deze service zetten mail/CODA alleen
     * de status, zonder issued_at/archive_hash/structured_reference
     * en zonder credit-cap-controle.
     *
     * prepareIssue(): controleer dat uitgifte mag (niet geannuleerd/
     * verwijderd, credit-cap bij concept-creditnota) en ken het
     * definitieve factuurnummer + OGM toe (GP-006), zodat ze al op
     * de PDF/in de mail staan. Wijzigt de status nog niet; een
     * concept dat zo een nummer kreeg kan daarna niet meer
     * verwijderd worden (alleen annuleren), anders ontstaat alsnog
     * een gat.
     *
     * @return array<string, mixed> de factuurrij
     */
    public static function prepareIssue(int $invoiceId): array
    {
        $ownTx = !Database::inTransaction();
        if ($ownTx) {
            Database::beginTransaction();
        }
        try {
            $invoice = self::lockInvoiceRow($invoiceId);
            self::assertIssuable($invoice);
            if (($invoice['payment_status'] ?? 'concept') === 'concept') {
                self::assertCreditCap($invoice);
                self::assertRegimeLines($invoice);
            }
            [$number, $reference] = self::allocateDefinitiveNumber($invoice);
            if (
                $number !== (string) ($invoice['invoice_number'] ?? '')
                || $reference !== (string) ($invoice['structured_reference'] ?? '')
            ) {
                Database::execute(
                    'UPDATE invoices SET invoice_number = ?, structured_reference = ?
                     WHERE id = ?',
                    [$number, $reference !== '' ? $reference : null, $invoiceId]
                );
                self::moveCashbookReference(
                    (string) ($invoice['invoice_number'] ?? ''),
                    $number
                );
                $invoice['invoice_number'] = $number;
                $invoice['structured_reference'] = $reference !== '' ? $reference : null;
            }
            if ($ownTx) {
                Database::commit();
            }
            return $invoice;
        } catch (\Throwable $e) {
            if ($ownTx) {
                Database::rollback();
            }
            throw $e;
        }
    }

    /**
     * Geef een factuur uit: concept -> $targetStatus met definitief
     * factuurnummer + OGM (GP-006, atomair in deze transactie),
     * issued_at en archive_hash (snapshot incl. lijnen en nummer).
     * Al uitgegeven facturen worden idempotent aangevuld (legacy
     * rijen die via mail/CODA zonder hash zijn uitgegeven) zonder
     * nummer/status/hash te overschrijven. Draait mee in de
     * transactie van de caller als die er is.
     *
     * $wasConcept: caller heeft de status al omgezet (InvoiceController
     * update) maar de factuur was concept; credit-cap dan alsnog
     * controleren.
     */
    public static function issueInvoice(
        int $invoiceId,
        string $targetStatus = 'verstuurd',
        bool $wasConcept = false
    ): void {
        if (!in_array($targetStatus, ['open', 'verstuurd', 'deels_betaald', 'betaald', 'vervallen'], true)) {
            throw new ValidationException('Ongeldige uitgiftestatus: ' . $targetStatus);
        }
        $ownTx = !Database::inTransaction();
        if ($ownTx) {
            Database::beginTransaction();
        }
        try {
            $invoice = self::lockInvoiceRow($invoiceId);
            self::assertIssuable($invoice);
            $current = (string) ($invoice['payment_status'] ?? 'concept');
            if ($current === 'concept' || $wasConcept) {
                self::assertCreditCap($invoice);
                self::assertRegimeLines($invoice);
            }
            [$number, $reference] = self::allocateDefinitiveNumber($invoice);
            $hashLines = Database::fetchAll(
                'SELECT description, quantity, unit_price, vat_percentage
                 FROM invoice_lines WHERE invoice_id = ? ORDER BY id',
                [$invoiceId]
            );
            $hash = hash('sha256', (string) json_encode([
                $number,
                $invoice['type'] ?? '',
                $invoice['customer_id'] ?? '',
                $invoice['original_invoice_id'] ?? '',
                $invoice['issue_date'] ?? '',
                $invoice['service_date'] ?? '',
                $invoice['vat_regime'] ?? '',
                $invoice['vin'] ?? '',
                $invoice['subtotal'] ?? '',
                $invoice['vat_amount'] ?? '',
                $invoice['total'] ?? '',
                $reference,
                $hashLines,
            ]));
            $newStatus = $current === 'concept' ? $targetStatus : $current;
            Database::execute(
                'UPDATE invoices
                 SET invoice_number = ?,
                     payment_status = ?,
                     issued_at = COALESCE(issued_at, ?),
                     archive_hash = COALESCE(archive_hash, ?),
                     structured_reference = ?,
                     sent_date = CASE WHEN ? = \'verstuurd\'
                         THEN COALESCE(sent_date, ?) ELSE sent_date END,
                     updated_at = ?
                 WHERE id = ?',
                [
                    $number,
                    $newStatus,
                    date('Y-m-d H:i:s'),
                    $hash,
                    $reference !== '' ? $reference : null,
                    $targetStatus,
                    date('Y-m-d'),
                    date('Y-m-d H:i:s'),
                    $invoiceId,
                ]
            );
            self::moveCashbookReference(
                (string) ($invoice['invoice_number'] ?? ''),
                $number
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

    /**
     * GP-006: definitief nummer + OGM voor een factuur/creditnota.
     *
     * - Offerte: geen factuurnummer/OGM, ook niet bij versturen;
     *   ze verbruikt geen volgnummer uit de factuurreeks.
     * - Al definitief genummerd (uitgegeven, via prepareIssue, of
     *   legacy-concept van vóór de fix): nummer blijft staan
     *   (kan al gedeeld zijn), alleen een ontbrekende OGM wordt
     *   aangevuld. Idempotent bij dubbele uitgifte.
     * - Concept-aanduiding: volgnummer = hoogste bestaande nummer
     *   in de lopende jaarreeks + 1. Alle rijen tellen mee (ook
     *   concepten/geannuleerd/soft-deleted met een definitief
     *   nummer), zodat nooit een bestaand nummer hergebruikt
     *   wordt; een hard-verwijderd ongenummerd concept heeft geen
     *   nummer verbruikt en laat dus geen gat.
     *
     * Race: op MySQL serialiseert een rij-lock op company_settings
     * (id=1) gelijktijdige uitgiftes tot na de commit van de
     * caller-transactie, zodat twee uitgiftes nooit hetzelfde
     * volgnummer berekenen; de UNIQUE op invoice_number vangt de
     * rest af. OGM blijft op het factuur-id gebaseerd (CODA-match
     * decodeert dat), maar wordt pas hier toegekend.
     *
     * @param array<string, mixed> $invoice gelockte factuurrij
     * @return array{0: string, 1: string} [nummer, OGM]
     */
    private static function allocateDefinitiveNumber(array $invoice): array
    {
        $current = (string) ($invoice['invoice_number'] ?? '');
        $reference = (string) ($invoice['structured_reference'] ?? '');
        if (($invoice['type'] ?? 'factuur') === 'offerte') {
            return [$current, $reference];
        }
        if (
            $current !== ''
            && !CompanySettings::isConceptNumber($current)
            && !str_starts_with($current, 'TMP-')
        ) {
            if ($reference === '') {
                $reference = BelgianInvoice::structuredReference((int) $invoice['id']);
            }
            return [$current, $reference];
        }
        if (Database::getInstance()->getAttribute(\PDO::ATTR_DRIVER_NAME) === 'mysql') {
            Database::execute('INSERT IGNORE INTO company_settings (id) VALUES (1)');
            Database::fetchOne(
                'SELECT id FROM company_settings WHERE id = 1 FOR UPDATE'
            );
        }
        $prefix = CompanySettings::invoiceNumberPrefix();
        $like = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $prefix) . '%';
        $rows = Database::fetchAll(
            'SELECT invoice_number FROM invoices WHERE invoice_number LIKE ?',
            [$like]
        );
        $max = 0;
        foreach ($rows as $row) {
            $suffix = substr((string) $row['invoice_number'], strlen($prefix));
            if ($suffix !== '' && ctype_digit($suffix)) {
                $max = max($max, (int) $suffix);
            }
        }
        if ($reference === '') {
            $reference = BelgianInvoice::structuredReference((int) $invoice['id']);
        }
        return [CompanySettings::invoiceNumber($max + 1), $reference];
    }

    /**
     * Een handmatige kasboekboeking op de concept-aanduiding
     * verhuist mee naar het definitieve nummer; anders vindt de
     * betaalstatus-reconciliatie (referentie = factuurnummer)
     * haar na uitgifte niet meer terug.
     */
    private static function moveCashbookReference(string $from, string $to): void
    {
        if ($from === $to || !CompanySettings::isConceptNumber($from)) {
            return;
        }
        try {
            Database::execute(
                "UPDATE cashbook_entries SET reference = ?
                 WHERE reference = ? AND category = 'factuur_betaling'",
                [$to, $from]
            );
        } catch (\Throwable) {
            // Geen kasboektabel (minimale test-DB): niets te verhuizen.
        }
    }

    /**
     * GP-067: een concept met lijnen die tegen het btw-regime ingaan
     * (legacy of via een omweg ontstaan) mag niet uitgegeven worden;
     * correctie kan nog zolang het een concept is. Al uitgegeven
     * facturen worden hier niet geblokkeerd (idempotent pad).
     *
     * @param array<string, mixed> $invoice
     */
    private static function assertRegimeLines(array $invoice): void
    {
        $lines = Database::fetchAll(
            'SELECT vat_percentage FROM invoice_lines WHERE invoice_id = ? ORDER BY id',
            [(int) $invoice['id']]
        );
        if ($lines === []) {
            return;
        }
        $errors = BelgianInvoice::regimeLineErrors(
            $lines,
            (string) ($invoice['vat_regime'] ?? 'standaard')
        );
        if ($errors !== []) {
            throw new ValidationException(implode('; ', $errors));
        }
    }

    /** @return array<string, mixed> */
    private static function lockInvoiceRow(int $invoiceId): array
    {
        $lock = Database::getInstance()->getAttribute(\PDO::ATTR_DRIVER_NAME) === 'mysql'
            ? ' FOR UPDATE' : '';
        $invoice = Database::fetchOne(
            'SELECT * FROM invoices WHERE id = ?' . $lock,
            [$invoiceId]
        );
        if (!$invoice) {
            throw new ResourceNotFoundException('Factuur niet gevonden');
        }
        return $invoice;
    }

    /** @param array<string, mixed> $invoice */
    private static function assertIssuable(array $invoice): void
    {
        if (!empty($invoice['deleted_at'])) {
            throw new ValidationException('Een verwijderde factuur kan niet uitgegeven worden');
        }
        if (($invoice['payment_status'] ?? '') === 'geannuleerd') {
            throw new ValidationException('Een geannuleerde factuur kan niet uitgegeven worden');
        }
    }

    /**
     * Credit-cap bij uitgifte: totaal van alle niet-geannuleerde
     * creditnota's op het origineel mag het origineel niet
     * overschrijden (lijnen van een concept kunnen intussen
     * opgeblazen zijn). NULL-status telt mee (GP-037).
     *
     * @param array<string, mixed> $invoice
     */
    private static function assertCreditCap(array $invoice): void
    {
        if (($invoice['type'] ?? '') !== 'creditnota' || empty($invoice['original_invoice_id'])) {
            return;
        }
        $lock = Database::getInstance()->getAttribute(\PDO::ATTR_DRIVER_NAME) === 'mysql'
            ? ' FOR UPDATE' : '';
        $original = Database::fetchOne(
            'SELECT total FROM invoices WHERE id = ?' . $lock,
            [(int) $invoice['original_invoice_id']]
        );
        if (!$original) {
            throw new ValidationException('Originele factuur van creditnota niet gevonden');
        }
        $credited = Database::fetchOne(
            "SELECT COALESCE(SUM(total), 0) AS credited FROM invoices
             WHERE original_invoice_id = ? AND type = 'creditnota'
               AND COALESCE(payment_status, 'concept') <> 'geannuleerd'
               AND deleted_at IS NULL",
            [(int) $invoice['original_invoice_id']]
        );
        if ((float) ($credited['credited'] ?? 0) > (float) $original['total'] + 0.01) {
            throw new ValidationException(
                'Creditnota overschrijdt het totaal van de originele factuur'
            );
        }
    }

    /**
     * Zet een werkorder op INVOICED. Dit is de ENIGE route naar die status:
     * generieke statuswissels (WorkorderStatusService) weigeren INVOICED,
     * zodat INVOICED altijd een actieve factuur impliceert. Draait mee in
     * de transactie van de caller.
     */
    public static function markWorkorderInvoiced(int $workorderId): void
    {
        // GP-038: alleen een actieve factuur (type=factuur, niet
        // geannuleerd/verwijderd) mag de werkorder op INVOICED
        // zetten. Een offerte met workorder_id blokkeerde zo de
        // echte factuur; de EXISTS-guard maakt dat onmogelijk,
        // ook als een caller de markering per ongeluk aanroept.
        $stmt = Database::execute(
            "UPDATE workorders SET status = 'INVOICED', updated_at = ?
             WHERE id = ? AND status = 'COMPLETED'
               AND EXISTS (
                   SELECT 1 FROM invoices
                   WHERE workorder_id = workorders.id
                     AND COALESCE(type, 'factuur') = 'factuur'
                     AND COALESCE(payment_status, 'concept') <> 'geannuleerd'
                     AND deleted_at IS NULL
               )",
            [date('Y-m-d H:i:s'), $workorderId]
        );
        if ($stmt->rowCount() > 0) {
            self::logWorkorderStatus($workorderId, 'COMPLETED', 'INVOICED', 'Factuur aangemaakt');
        }
        // GP-082: al afgeleverd vóór facturatie blijft DELIVERED;
        // de actieve factuur is dan de facturatiecontext, geen
        // statusregressie naar INVOICED.
    }

    /**
     * Draai INVOICED terug naar COMPLETED als er geen actieve (niet-
     * geannuleerde) factuur meer aan het werkorder hangt — na annuleren
     * of verwijderen van de enige factuur is het werkorder zo opnieuw
     * factureerbaar. Draait mee in de transactie van de caller; de
     * annulering/verwijdering moet dus al gebeurd zijn.
     */
    public static function releaseWorkorderIfNoActiveInvoice(int $workorderId): void
    {
        // GP-038: alleen actieve facturen tellen; een offerte of
        // soft-deleted factuur mag de release niet blokkeren.
        $active = Database::fetchOne(
            "SELECT COUNT(*) AS c FROM invoices
             WHERE workorder_id = ?
               AND COALESCE(type, 'factuur') = 'factuur'
               AND COALESCE(payment_status, 'concept') <> 'geannuleerd'
               AND deleted_at IS NULL",
            [$workorderId]
        );
        if ((int) ($active['c'] ?? 0) > 0) {
            return;
        }
        $stmt = Database::execute(
            "UPDATE workorders SET status = 'COMPLETED', updated_at = ? WHERE id = ? AND status = 'INVOICED'",
            [date('Y-m-d H:i:s'), $workorderId]
        );
        if ($stmt->rowCount() > 0) {
            self::logWorkorderStatus(
                $workorderId,
                'INVOICED',
                'COMPLETED',
                'Factuur geannuleerd/verwijderd; werkorder opnieuw factureerbaar'
            );
        }
    }

    private static function logWorkorderStatus(
        int $workorderId,
        string $from,
        string $to,
        string $reason
    ): void {
        Database::execute(
            'INSERT INTO workorder_status_history
                (workorder_id, from_status, to_status, transition_type, reason, changed_by, changed_by_name, changed_by_role)
             VALUES (?, ?, ?, ?, ?, 0, ?, ?)',
            [
                $workorderId,
                $from,
                $to,
                $to === 'INVOICED' ? 'forward' : 'backward',
                $reason,
                'System',
                'system',
            ]
        );
    }

    /**
     * @return array{message: string, invoice_id: int, sent_to: string}
     */
    public function sendEmail(int $invoiceId): array
    {
        if (\GaragePro\Config\DemoMode::enabled()) {
            throw new ValidationException('Uitgaande mail is uitgeschakeld in de demo');
        }
        if ($invoiceId <= 0) {
            throw new ValidationException('Ongeldig factuur-ID');
        }

        // GP-039: uitgifte voorbereiden (cap/referentie/geannuleerd)
        // vóór verzending, zodat een geweigerde factuur niet gemaild
        // wordt en de referentie al op het document staat.
        self::prepareIssue($invoiceId);

        $db = Database::getInstance();

        $stmt = $db->prepare(
            "SELECT i.*, c.email AS customer_email, c.company_name, c.first_name, c.name AS last_name
             FROM invoices i
             LEFT JOIN customers c ON c.id = i.customer_id
             WHERE i.id = ? LIMIT 1"
        );
        $stmt->execute([$invoiceId]);
        $invoice = $stmt->fetch(\PDO::FETCH_ASSOC);

        if (!$invoice) {
            throw new ResourceNotFoundException('Factuur niet gevonden');
        }

        $toEmail = trim((string) ($invoice['customer_email'] ?? ''));
        if ($toEmail === '' || !filter_var($toEmail, FILTER_VALIDATE_EMAIL)) {
            throw new ValidationException('Klant heeft geen geldig emailadres');
        }

        $bedrijf = Database::fetchOne('SELECT * FROM company_settings WHERE id = 1') ?? [];
        $bedrijfNaam = $bedrijf['company_name'] ?? 'GaragePro';
        $bedrijfMail = $bedrijf['email'] ?? 'noreply@garagepro.be';

        $klantNaam = ($invoice['company_name'] ?? '')
            ?: trim((string) ($invoice['first_name'] ?? '') . ' ' . (string) ($invoice['last_name'] ?? ''));
        $invoiceNumber = $invoice['invoice_number'] ?? "#{$invoiceId}";
        $totaal = number_format((float) ($invoice['total'] ?? 0), 2, ',', '.');

        $subject = "Factuur {$invoiceNumber} — {$bedrijfNaam}";

        $bedrijfNaamHtml = \GaragePro\Utils\Html::e($bedrijfNaam);
        $klantNaamHtml = \GaragePro\Utils\Html::e($klantNaam);
        $invoiceNumberHtml = \GaragePro\Utils\Html::e($invoiceNumber);
        $htmlBody = "<!DOCTYPE html><html><body style='font-family:Arial,sans-serif;color:#333'>
            <h2 style='color:#c18e1f'>{$bedrijfNaamHtml}</h2>
            <p>Beste {$klantNaamHtml},</p>
            <p>Gelieve bijgaand factuur <strong>{$invoiceNumberHtml}</strong> te vinden voor een totaal bedrag van
            <strong style='color:#16a34a'>&euro; {$totaal}</strong>.</p>
            <p>Betaal uiterlijk op de vervaldatum vermeld op de factuur.</p>
            <hr><p style='font-size:12px;color:#666'>{$bedrijfNaamHtml} &mdash; verstuurd via GaragePro</p>
            </body></html>";

        $headers  = "MIME-Version: 1.0\r\n";
        $headers .= "Content-type: text/html; charset=UTF-8\r\n";
        $headers .= "From: {$bedrijfNaam} <{$bedrijfMail}>\r\n";
        $headers .= "Reply-To: {$bedrijfMail}\r\n";

        $sent = mail($toEmail, $subject, $htmlBody, $headers);

        if (!$sent) {
            $this->logError('Invoice sendEmail: mail() mislukt', [
                'invoice_id' => $invoiceId,
                'to' => $toEmail,
            ]);

            throw new \RuntimeException('E-mail kon niet worden verstuurd (controleer de mailconfiguratie)');
        }

        // Uitgifte via de gedeelde service: issued_at/archive_hash/
        // referentie + concept -> verstuurd (GP-039).
        self::issueInvoice($invoiceId, 'verstuurd');

        $this->logInfo('Invoice verstuurd per e-mail', [
            'invoice_id' => $invoiceId,
            'to' => $toEmail,
        ]);

        return [
            'message' => "Factuur {$invoiceNumber} verstuurd naar {$toEmail}",
            'invoice_id' => $invoiceId,
            'sent_to' => $toEmail,
        ];
    }
}
