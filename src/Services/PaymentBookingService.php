<?php

declare(strict_types=1);

namespace GaragePro\Services;

use GaragePro\Core\Database;
use GaragePro\Exceptions\ResourceNotFoundException;
use GaragePro\Exceptions\ValidationException;

/**
 * PaymentBookingService — GP-040: één boekingsservice voor alle
 * betaalpaden (handmatig betaald zetten, Sepay, CODA, handmatige
 * kasboekregels).
 *
 * Vóór deze service markeerde Sepay betaald zonder kasboekregel,
 * triggerde een handmatige kasboekregel `factuur_betaling` geen
 * statusupdate en herberekende soft-delete van een boeking de
 * factuurstatus niet, zodat status en kasboek uiteenliepen.
 *
 * Alle methodes zijn atomair (eigen transactie als de caller er
 * geen heeft) en idempotent: opnieuw boeken van een al betaalde
 * factuur boekt alleen het nog openstaande restbedrag (meestal 0).
 */
class PaymentBookingService
{
    /**
     * Pure statusafleiding uit het totaal ontvangen bedrag.
     * Betaald alleen bij (vrijwel) volledige betaling; deels bij een
     * deelbetaling; bij nul ontvangen draait een eerder betaald/deels
     * terug naar verstuurd/open (of vervallen als de termijn
     * verstreken is). Concept/open/verstuurd/geannuleerd zonder
     * betaling blijven.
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
            if (
                $sentDate !== null && $sentDate !== ''
                && $dueDate !== null && $dueDate !== '' && $dueDate < $today
            ) {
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
     * hangen (een gekoppelde handmatige boeking telt al via de
     * CODA-som; dubbel tellen zou een deelbetaling als volledig
     * laten lijken). Een conceptfactuur met betaling wordt eerst
     * uitgegeven (GP-039). Draait mee in de transactie van de caller.
     */
    public static function recalculate(int $invoiceId): void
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

        if (($invoice['payment_status'] ?? '') === 'concept' && $status !== 'concept') {
            InvoiceService::issueInvoice($invoiceId, $status);
        }

        Database::execute(
            'UPDATE invoices SET payment_status = ?, paid_date = ? WHERE id = ?',
            [$status, $paidDate, $invoiceId]
        );
    }

    /**
     * Markeer een factuur betaald én boek het nog openstaande
     * restbedrag in het kasboek (categorie factuur_betaling,
     * referentie = factuurnummer), atomair en idempotent. Wat al
     * via CODA of een eerdere boeking binnenkwam wordt niet nog
     * eens geboekt; komt de banktransactie later alsnog via CODA
     * binnen, dan koppelt CodaService die aan deze boeking i.p.v.
     * dubbel te boeken. Een conceptfactuur wordt eerst uitgegeven.
     *
     * @return float het nu geboekte bedrag (0 als al volledig geboekt)
     */
    public static function bookPaidRemaining(
        int $invoiceId,
        string $paymentMethod = 'bank',
        ?string $paidDate = null,
        string $descriptionPrefix = 'Betaling factuur'
    ): float {
        $ownTx = !Database::inTransaction();
        if ($ownTx) {
            Database::beginTransaction();
        }
        try {
            $lock = Database::getInstance()->getAttribute(\PDO::ATTR_DRIVER_NAME) === 'mysql'
                ? ' FOR UPDATE' : '';
            $invoice = Database::fetchOne(
                'SELECT * FROM invoices WHERE id = ?' . $lock,
                [$invoiceId]
            );
            if (!$invoice || !empty($invoice['deleted_at'])) {
                throw new ResourceNotFoundException('Factuur niet gevonden');
            }
            if (($invoice['payment_status'] ?? '') === 'geannuleerd') {
                throw new ValidationException('Een geannuleerde factuur kan niet betaald worden');
            }
            if (($invoice['payment_status'] ?? '') === 'concept') {
                InvoiceService::issueInvoice($invoiceId, 'betaald');
                $invoice = Database::fetchOne(
                    'SELECT * FROM invoices WHERE id = ?',
                    [$invoiceId]
                ) ?? $invoice;
            }

            $ref = (string) ($invoice['invoice_number'] ?? ('#' . $invoiceId));
            $manualNet = Database::fetchOne(
                "SELECT COALESCE(SUM(CASE WHEN type = 'uit' THEN -amount ELSE amount END), 0) AS net
                 FROM cashbook_entries
                 WHERE reference = ? AND category = 'factuur_betaling' AND deleted_at IS NULL",
                [$ref]
            );
            $codaPaid = Database::fetchOne(
                'SELECT COALESCE(SUM(amount), 0) AS paid FROM coda_transactions
                 WHERE matched_invoice_id = ? AND is_reconciled = 1 AND amount > 0',
                [$invoiceId]
            );
            // Een aan CODA gekoppelde handmatige boeking zit in beide
            // sommen; tel hem één keer (via CODA).
            $linkedManual = Database::fetchOne(
                "SELECT COALESCE(SUM(cb.amount), 0) AS linked
                 FROM cashbook_entries cb
                 JOIN coda_transactions ct ON ct.cashbook_entry_id = cb.id
                 WHERE cb.reference = ? AND cb.category = 'factuur_betaling'
                   AND cb.type = 'in' AND cb.deleted_at IS NULL
                   AND ct.is_reconciled = 1",
                [$ref]
            );
            $alreadyBooked = (float) ($manualNet['net'] ?? 0)
                + (float) ($codaPaid['paid'] ?? 0)
                - (float) ($linkedManual['linked'] ?? 0);
            $remaining = CodaService::remainingBookingAmount(
                (float) ($invoice['total'] ?? 0),
                $alreadyBooked
            );

            $date = $paidDate ?? ($invoice['paid_date'] ?? null) ?? date('Y-m-d');
            if ($remaining > 0) {
                Database::execute(
                    'INSERT INTO cashbook_entries
                        (date, type, amount, description, category, reference, payment_method, created_at)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
                    [
                        $date,
                        'in',
                        $remaining,
                        $descriptionPrefix . ' ' . $ref,
                        'factuur_betaling',
                        $ref,
                        $paymentMethod,
                        date('Y-m-d H:i:s'),
                    ]
                );
            }
            Database::execute(
                "UPDATE invoices SET payment_status = 'betaald', paid_date = ? WHERE id = ?",
                [$date, $invoiceId]
            );
            if ($ownTx) {
                Database::commit();
            }
            return $remaining;
        } catch (\Throwable $e) {
            if ($ownTx) {
                Database::rollback();
            }
            throw $e;
        }
    }

    /**
     * Synchroniseer de factuurstatus na een handmatige kasboekregel
     * (aanmaak of soft-delete): alleen regels met categorie
     * factuur_betaling en een referentie die een factuurnummer is,
     * raken een factuur.
     *
     * @param array<string, mixed> $entry
     */
    public static function syncForCashbookEntry(array $entry): void
    {
        if (($entry['category'] ?? null) !== 'factuur_betaling') {
            return;
        }
        $reference = trim((string) ($entry['reference'] ?? ''));
        if ($reference === '') {
            return;
        }
        $invoice = Database::fetchOne(
            'SELECT id FROM invoices WHERE invoice_number = ? AND deleted_at IS NULL',
            [$reference]
        );
        if ($invoice) {
            self::recalculate((int) $invoice['id']);
        }
    }
}
