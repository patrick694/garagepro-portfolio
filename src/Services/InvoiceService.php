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
            $stmt = $db->prepare('SELECT * FROM workorders WHERE id = ? LIMIT 1 FOR UPDATE');
            $stmt->execute([$workorderId]);
            $workorder = $stmt->fetch(\PDO::FETCH_ASSOC);

            if (!$workorder) {
                throw new ResourceNotFoundException('Werkorder niet gevonden');
            }
            if (($workorder['status'] ?? '') !== 'COMPLETED') {
                throw new ValidationException('Alleen een afgerond werkorder (COMPLETED) kan gefactureerd worden');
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

        // Tijdelijk uniek nummer; definitief nummer volgt uit het id
        // (prefix uit instellingen), dus geen MAX(id)-race.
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

                $realNumber = CompanySettings::invoiceNumber($invoiceId);
                if ($realNumber !== $invoiceNumber) {
                    $db->prepare('UPDATE invoices SET invoice_number = ? WHERE id = ?')
                        ->execute([$realNumber, $invoiceId]);
                    $invoiceNumber = $realNumber;
                }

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

        // sent_date altijd zetten bij verzenden (ook als status al
        // open/verstuurd was); concept gaat mee naar verstuurd.
        $db->prepare(
            "UPDATE invoices SET sent_date = COALESCE(sent_date, CURDATE()),
             payment_status = CASE WHEN payment_status = 'concept' THEN 'verstuurd' ELSE payment_status END
             WHERE id = ?"
        )->execute([$invoiceId]);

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
