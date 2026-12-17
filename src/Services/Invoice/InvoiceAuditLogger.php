<?php

declare(strict_types=1);

namespace GaragePro\Services\Invoice;

use GaragePro\Core\Database;

/**
 * InvoiceAuditLogger — Logt email-verzendingen in de invoice_emails tabel.
 */
class InvoiceAuditLogger
{
    public function log(
        int $invoiceId,
        string $sentTo,
        int $sentBy,
        string $subject,
        string $bodyPreview,
        bool $hasPdf,
        string $status,
        ?string $gmailMessageId
    ): void {
        Database::execute(
            "INSERT INTO invoice_emails
             (invoice_id, sent_to, sent_by, subject, body_preview, has_pdf, status, gmail_message_id, sent_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, NOW())",
            [
                $invoiceId,
                $sentTo,
                $sentBy,
                $subject,
                mb_substr($bodyPreview, 0, 500),
                $hasPdf ? 1 : 0,
                $status,
                $gmailMessageId,
            ]
        );
    }

    public function getHistory(int $invoiceId): array
    {
        return Database::fetchAll(
            "SELECT ie.*, u.name AS sent_by_name
             FROM invoice_emails ie
             LEFT JOIN users u ON u.id = ie.sent_by
             WHERE ie.invoice_id = ?
             ORDER BY ie.sent_at DESC",
            [$invoiceId]
        );
    }
}
