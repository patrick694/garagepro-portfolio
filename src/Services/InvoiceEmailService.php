<?php

declare(strict_types=1);

namespace GaragePro\Services;

use GaragePro\Core\Service;
use GaragePro\Services\Invoice\InvoiceAuditLogger;
use GaragePro\Services\Invoice\InvoiceDataProvider;
use GaragePro\Services\Invoice\InvoiceEmailRenderer;
use GaragePro\Services\Invoice\InvoicePdfService;

/**
 * InvoiceEmailService — Dunne orchestrator die facturen verstuurt via Gmail API.
 *
 * Delegeert alle gespecialiseerde verantwoordelijkheden:
 *  - Data laden    → InvoiceDataProvider
 *  - Email HTML    → InvoiceEmailRenderer
 *  - PDF generatie → InvoicePdfService
 *  - Audit log     → InvoiceAuditLogger
 *  - Gmail API     → GmailService
 */
class InvoiceEmailService extends Service
{
    private GmailService $gmail;
    private int $gmailUserId;

    private InvoiceDataProvider $data;
    private InvoiceEmailRenderer $renderer;
    private InvoicePdfService $pdfService;
    private InvoiceAuditLogger $auditLogger;

    public function __construct(int $gmailUserId = 2)
    {
        parent::__construct();
        $this->gmail       = new GmailService();
        $this->gmailUserId = $gmailUserId;

        $this->data        = new InvoiceDataProvider();
        $this->renderer    = new InvoiceEmailRenderer();
        $this->pdfService  = new InvoicePdfService($this->renderer);
        $this->auditLogger = new InvoiceAuditLogger();
    }

    // =========================================================================
    // PUBLIC API
    // =========================================================================

    /**
     * Verstuur een factuur/offerte/creditnota per email met PDF-bijlage.
     *
     * @param int         $invoiceId     Invoice ID
     * @param int         $sentBy        User ID die verstuurt
     * @param string|null $toEmail       Optioneel: override email (anders klant-email)
     * @param string|null $customSubject Optioneel: override onderwerp
     * @param string|null $customMessage Optioneel: extra bericht in de email
     * @return array{success: bool, message: string, gmail_message_id?: string}
     */
    public function sendInvoiceEmail(
        int $invoiceId,
        int $sentBy,
        ?string $toEmail = null,
        ?string $customSubject = null,
        ?string $customMessage = null
    ): array {
        // 0. GP-039: uitgifte voorbereiden (geannuleerd/cap weigeren,
        // referentie zetten) vóór PDF-generatie en verzending.
        try {
            InvoiceService::prepareIssue($invoiceId);
        } catch (\GaragePro\Exceptions\ValidationException $e) {
            return ['success' => false, 'message' => $e->getMessage()];
        } catch (\GaragePro\Exceptions\ResourceNotFoundException) {
            return ['success' => false, 'message' => 'Factuur niet gevonden'];
        }
        // 1. Laad volledige factuurdata
        $invoice = $this->data->loadInvoiceData($invoiceId);
        if (!$invoice) {
            return ['success' => false, 'message' => 'Factuur niet gevonden'];
        }

        // 2. Bepaal ontvanger
        $recipientEmail = $toEmail ?: ($invoice['customer']['email'] ?? null);
        if (!$recipientEmail || !filter_var($recipientEmail, FILTER_VALIDATE_EMAIL)) {
            return ['success' => false, 'message' => 'Geen geldig emailadres gevonden voor deze klant'];
        }

        // 3. Bedrijfsgegevens laden
        $bedrijf = $this->data->getBedrijf();

        // 4. Type-specifieke labels
        $typeLabel = $this->renderer->getTypeLabel($invoice['type'] ?? 'factuur');
        $docNumber = $invoice['invoice_number'] ?? "#{$invoiceId}";

        // 5. Onderwerp
        $subject = $customSubject ?: "{$typeLabel} {$docNumber} — {$bedrijf['naam']}";

        // 6. Genereer HTML + plain-text email body
        $htmlBody = $this->renderer->buildEmailHtml($invoice, $bedrijf, $typeLabel, $customMessage);
        $textBody = $this->renderer->buildEmailText($invoice, $bedrijf, $typeLabel, $customMessage);

        // 7. Genereer PDF
        $pdfContent = $this->pdfService->generatePdf($invoice, $bedrijf, $typeLabel);

        // 8. Bestandsnaam voor PDF
        $safeNumber  = preg_replace('/[^a-zA-Z0-9\-_]/', '_', $docNumber);
        $pdfFilename = "{$typeLabel}_{$safeNumber}.pdf";

        // 9. Verstuur via Gmail API
        try {
            $result = $this->gmail->sendEmail(
                $this->gmailUserId,
                $recipientEmail,
                $subject,
                $textBody,
                $htmlBody,
                [
                    [
                        'filename' => $pdfFilename,
                        'mime'     => 'application/pdf',
                        'content'  => $pdfContent,
                    ]
                ]
            );

            if (!$result['success']) {
                $this->auditLogger->log($invoiceId, $recipientEmail, $sentBy, $subject, $textBody, true, 'error', null);
                return ['success' => false, 'message' => 'Gmail API fout: ' . ($result['error'] ?? 'Onbekend')];
            }

            $gmailMessageId = $result['message_id'] ?? null;

            // 10. Log in invoice_emails tabel
            $this->auditLogger->log($invoiceId, $recipientEmail, $sentBy, $subject, $textBody, true, 'sent', $gmailMessageId);

            // 11. Update sent_date + payment_status
            $this->data->markAsSent($invoiceId);

            $this->logger->info('Invoice email verstuurd', [
                'invoice_id' => $invoiceId,
                'to'         => $recipientEmail,
                'gmail_id'   => $gmailMessageId,
            ]);

            return [
                'success'          => true,
                'message'          => "{$typeLabel} succesvol verstuurd naar {$recipientEmail}",
                'gmail_message_id' => $gmailMessageId,
            ];
        } catch (\Exception $e) {
            $this->auditLogger->log($invoiceId, $recipientEmail, $sentBy, $subject, $textBody, true, 'error', null);
            $this->logger->error('Invoice email fout', [
                'invoice_id' => $invoiceId,
                'error'      => $e->getMessage(),
            ]);
            return ['success' => false, 'message' => 'Fout bij verzenden: ' . $e->getMessage()];
        }
    }

    /**
     * Stuur een betalingsherinnering naar de klant van een vervallen factuur.
     * Werkt zonder PDF-bijlage en gebruikt een vereenvoudigd email-template.
     *
     * @return array{success: bool, message_id?: string, error?: string, from?: string, needs_reauth?: bool}
     */
    public function sendReminder(int $invoiceId): array
    {
        $invoice = $this->data->loadInvoiceData($invoiceId);
        if (!$invoice) {
            return ['success' => false, 'message' => 'Factuur niet gevonden'];
        }

        $recipientEmail = $invoice['customer']['email'] ?? null;
        if (!$recipientEmail || !filter_var($recipientEmail, FILTER_VALIDATE_EMAIL)) {
            return ['success' => false, 'message' => 'Geen geldig emailadres voor klant'];
        }

        $bedrijf   = $this->data->getBedrijf();
        $docNumber = $invoice['invoice_number'] ?? "#{$invoiceId}";
        $dueDate   = $invoice['due_date'] ?? '—';
        $klantNaam = trim(
            ($invoice['customer']['first_name'] ?? '') . ' ' .
            ($invoice['customer']['name']       ?? '')
        ) ?: ($invoice['customer']['company_name'] ?? 'klant');

        $subject = "Herinnering: factuur {$docNumber} is vervallen — {$bedrijf['naam']}";

        $htmlBody = $this->buildReminderHtml($invoice, $bedrijf, $klantNaam, $docNumber, $dueDate);
        $textBody = "Geachte {$klantNaam},\n\nFactuur {$docNumber} (vervaldatum {$dueDate}) staat nog open.\nGelieve te betalen op {$bedrijf['iban']}.\n\nMet vriendelijke groeten,\n{$bedrijf['naam']}";

        $result = $this->gmail->sendEmail(
            $this->gmailUserId,
            $recipientEmail,
            $subject,
            $textBody,
            $htmlBody
        );

        $this->auditLogger->log(
            $invoiceId,
            $recipientEmail,
            0, // systeem-actie (cron)
            $subject,
            mb_substr($textBody, 0, 300),
            false,
            $result['success'] ? 'sent' : 'failed',
            $result['message_id'] ?? null
        );

        return $result;
    }

    /**
     * Haal verzendhistorie op voor een factuur.
     *
     * @return array<int, array<string, mixed>>
     */
    public function getEmailHistory(int $invoiceId): array
    {
        return $this->auditLogger->getHistory($invoiceId);
    }

    // =========================================================================
    // PRIVATE HELPERS
    // =========================================================================

    private function buildReminderHtml(array $invoice, array $bedrijf, string $klantNaam, string $docNumber, string $dueDate): string
    {
        $total = number_format((float)($invoice['total'] ?? 0), 2, ',', '.');

        return <<<HTML
<!DOCTYPE html>
<html lang="nl">
<head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1.0"></head>
<body style="margin:0;padding:0;background:#F1F5F9;font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,sans-serif;">
<table width="100%" cellpadding="0" cellspacing="0" style="background:#F1F5F9;padding:20px;">
<tr><td align="center">
<table width="600" cellpadding="0" cellspacing="0" style="background:white;border-radius:12px;overflow:hidden;box-shadow:0 2px 8px rgba(0,0,0,0.08);">
<tr><td style="background:#DC2626;padding:30px 40px;text-align:center;">
  <h1 style="margin:0;color:white;font-size:22px;">{$bedrijf['naam']}</h1>
  <p style="margin:8px 0 0;color:#FCA5A5;font-size:14px;">Betalingsherinnering</p>
</td></tr>
<tr><td style="padding:32px 40px;">
  <p style="font-size:15px;color:#334155;">Geachte {$klantNaam},</p>
  <p style="font-size:15px;color:#334155;">Onze administratie wijst ons erop dat onderstaande factuur nog niet vereffend is:</p>
  <table width="100%" style="background:#FEF2F2;border:1px solid #FECACA;border-radius:8px;margin:16px 0;" cellpadding="14" cellspacing="0">
    <tr><td><strong style="color:#64748B;font-size:12px;">FACTUURNUMMER</strong><br><span style="color:#1E293B;font-weight:600;">{$docNumber}</span></td></tr>
    <tr><td style="border-top:1px solid #FECACA;"><strong style="color:#64748B;font-size:12px;">VERVALDATUM</strong><br><span style="color:#DC2626;font-weight:700;">{$dueDate}</span></td></tr>
    <tr><td style="border-top:1px solid #FECACA;"><strong style="color:#64748B;font-size:12px;">OPENSTAAND BEDRAG</strong><br><span style="color:#DC2626;font-weight:700;font-size:18px;">&euro; {$total}</span></td></tr>
  </table>
  <p style="font-size:14px;color:#334155;">Gelieve dit bedrag zo snel mogelijk over te maken op <strong>{$bedrijf['iban']}</strong> met vermelding van het factuurnummer.</p>
  <p style="font-size:14px;color:#334155;">Heeft u vragen? Neem contact op via <a href="mailto:{$bedrijf['email']}" style="color:#1D4ED8;">{$bedrijf['email']}</a> of {$bedrijf['tel']}.</p>
</td></tr>
<tr><td style="background:#F8FAFC;padding:16px 40px;border-top:1px solid #E2E8F0;text-align:center;">
  <p style="margin:0;color:#64748B;font-size:13px;">Met vriendelijke groeten &mdash; {$bedrijf['naam']}</p>
  <p style="margin:4px 0 0;color:#94A3B8;font-size:11px;">BTW: {$bedrijf['btw']} | IBAN: {$bedrijf['iban']}</p>
</td></tr>
</table>
</td></tr></table>
</body></html>
HTML;
    }
}
