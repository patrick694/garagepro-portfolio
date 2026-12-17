<?php

declare(strict_types=1);

namespace GaragePro\Services\Invoice;

use Dompdf\Dompdf;
use Dompdf\Options;

/**
 * InvoicePdfService — Genereert PDF-bijlagen voor facturen via Dompdf.
 */
class InvoicePdfService
{
    private InvoiceEmailRenderer $renderer;

    public function __construct(InvoiceEmailRenderer $renderer)
    {
        $this->renderer = $renderer;
    }

    public function generatePdf(array $invoice, array $bedrijf, string $typeLabel): string
    {
        $html = $this->buildPdfHtml($invoice, $bedrijf, $typeLabel);

        $options = new Options();
        $options->set('isHtml5ParserEnabled', true);
        $options->set('isRemoteEnabled', false);
        $options->set('defaultFont', 'Helvetica');
        $options->set('isFontSubsettingEnabled', true);

        $dompdf = new Dompdf($options);
        $dompdf->loadHtml($html);
        $dompdf->setPaper('A4', 'portrait');
        $dompdf->render();

        return $dompdf->output();
    }

    private function buildPdfHtml(array $invoice, array $bedrijf, string $typeLabel): string
    {
        $docNumber = htmlspecialchars($invoice['invoice_number'] ?? '');
        $issueDate = !empty($invoice['issue_date']) ? date('d/m/Y', strtotime($invoice['issue_date'])) : '';
        $dueDate   = !empty($invoice['due_date'])   ? date('d/m/Y', strtotime($invoice['due_date']))   : '';
        $customer  = $invoice['customer'] ?? [];
        $lines     = $invoice['lines']    ?? [];
        $subtotal  = number_format((float)($invoice['subtotal']     ?? 0), 2, ',', '.');
        $vatAmount = number_format((float)($invoice['vat_amount']   ?? 0), 2, ',', '.');
        $total     = number_format((float)($invoice['total_amount'] ?? 0), 2, ',', '.');
        $notes     = htmlspecialchars($invoice['notes'] ?? '');

        $klantNaam     = htmlspecialchars($this->renderer->getCustomerDisplayName($customer));
        $klantAdres    = htmlspecialchars($customer['address']     ?? '');
        $klantPostcode = htmlspecialchars($customer['postal_code'] ?? '');
        $klantStad     = htmlspecialchars($customer['city']        ?? '');
        $klantBtw      = htmlspecialchars($customer['vat_number']  ?? '');

        $bedrijfNaam  = htmlspecialchars($bedrijf['naam']);
        $bedrijfAdres = htmlspecialchars($bedrijf['adres']);
        $bedrijfPC    = htmlspecialchars($bedrijf['postcode'] . ' ' . $bedrijf['stad']);
        $bedrijfTel   = htmlspecialchars($bedrijf['tel']       ?? '');
        $bedrijfEmail = htmlspecialchars($bedrijf['email']     ?? '');
        $bedrijfBtw   = htmlspecialchars($bedrijf['btw']       ?? '');
        $bedrijfIban  = htmlspecialchars($bedrijf['iban']      ?? '');
        $bedrijfRV    = htmlspecialchars($bedrijf['rechtsvorm'] ?? '');

        $linesHtml = '';
        foreach ($lines as $i => $line) {
            $desc      = htmlspecialchars($line['description']    ?? '');
            $qty       = number_format((float)($line['quantity']       ?? 1),  2, ',', '.');
            $price     = number_format((float)($line['unit_price']     ?? 0),  2, ',', '.');
            $vatPct    = number_format((float)($line['vat_percentage'] ?? 21), 1, ',', '.');
            $lineTotal = number_format((float)($line['total']          ?? 0),  2, ',', '.');
            $rowBg     = ($i % 2 === 0) ? '#ffffff' : '#f7f9fc';
            $linesHtml .= "<tr style=\"background:{$rowBg};\"><td style=\"padding:9px 12px;border-bottom:1px solid #e8ecf0;\">{$desc}</td>"
                . "<td style=\"padding:9px 12px;border-bottom:1px solid #e8ecf0;text-align:center;width:60px;\">{$qty}</td>"
                . "<td style=\"padding:9px 12px;border-bottom:1px solid #e8ecf0;text-align:right;width:90px;\">&euro;&nbsp;{$price}</td>"
                . "<td style=\"padding:9px 12px;border-bottom:1px solid #e8ecf0;text-align:center;width:50px;\">{$vatPct}%</td>"
                . "<td style=\"padding:9px 12px;border-bottom:1px solid #e8ecf0;text-align:right;width:90px;font-weight:bold;\">&euro;&nbsp;{$lineTotal}</td></tr>";
        }

        $btwKlantHtml   = $klantBtw    ? "<tr><td style=\"color:#888;font-size:10px;padding-top:2px;\">BTW: {$klantBtw}</td></tr>" : '';
        $telRow         = $bedrijfTel   ? "<tr><td style=\"color:#cce0ff;\">Tel: {$bedrijfTel}</td></tr>" : '';
        $emailRow       = $bedrijfEmail ? "<tr><td style=\"color:#cce0ff;\">{$bedrijfEmail}</td></tr>" : '';
        $btwRow         = $bedrijfBtw   ? "<tr><td style=\"color:#cce0ff;\">BTW: {$bedrijfBtw}</td></tr>" : '';
        $dueDateMetaRow = $dueDate ? "<td style=\"padding:0 24px 0 0;vertical-align:top;\"><div style=\"font-size:9px;color:#888;text-transform:uppercase;letter-spacing:0.8px;margin-bottom:3px;\">Vervaldatum</div><div style=\"font-weight:bold;font-size:12px;\">{$dueDate}</div></td>" : '';
        $notesHtml      = $notes  ? "<table style=\"width:100%;margin-top:20px;\"><tr><td style=\"padding:12px 16px;background:#fafafa;border-left:3px solid #c5d5e8;color:#666;font-style:italic;font-size:10px;\">{$notes}</td></tr></table>" : '';

        $paymentBox = '';
        if ($typeLabel === 'Factuur' && $bedrijfIban) {
            $dueDatePayment = $dueDate ? "<tr><td style=\"padding-top:6px;\">Vervaldatum: <strong style=\"color:#1A3557;\">{$dueDate}</strong></td></tr>" : '';
            $paymentBox = "<table style=\"width:100%;margin-top:24px;border-collapse:collapse;\"><tr>"
                . "<td style=\"padding:16px 20px;background:#eef5ff;border:1px solid #c5d8f5;border-left:4px solid #1A3557;\">"
                . "<div style=\"font-weight:bold;font-size:11px;color:#1A3557;margin-bottom:8px;text-transform:uppercase;letter-spacing:0.5px;\">Betalingsgegevens</div>"
                . "<table style=\"border-collapse:collapse;\">"
                . "<tr><td style=\"padding-bottom:4px;\">Rekeningnummer: <strong style=\"color:#1A3557;\">{$bedrijfIban}</strong></td></tr>"
                . "<tr><td style=\"padding-bottom:4px;\">Mededeling: <strong style=\"color:#1A3557;\">{$docNumber}</strong></td></tr>"
                . $dueDatePayment
                . "</table></td></tr></table>";
        }

        $rvFooter   = $bedrijfRV   ? " &mdash; {$bedrijfRV}"   : '';
        $btwFooter  = $bedrijfBtw  ? " &nbsp;|&nbsp; BTW: {$bedrijfBtw}"  : '';
        $ibanFooter = $bedrijfIban ? " &nbsp;|&nbsp; IBAN: {$bedrijfIban}" : '';

        return '<!DOCTYPE html><html lang="nl"><head><meta charset="UTF-8"><style>'
            . '* { box-sizing: border-box; } body { font-family: Helvetica, Arial, sans-serif; font-size: 11px; color: #2d3748; margin: 0; padding: 0; background: #fff; } .page-wrap { padding: 0 40px 40px 40px; }'
            . '</style></head><body>'
            . '<table style="width:100%;border-collapse:collapse;margin-bottom:0;"><tr>'
            . "<td style=\"background:#1A3557;padding:28px 40px 24px 40px;vertical-align:middle;width:60%;\"><div style=\"font-size:20px;font-weight:bold;color:#ffffff;margin-bottom:6px;\">{$bedrijfNaam}</div><table style=\"border-collapse:collapse;color:#9bbfd9;font-size:10px;line-height:1.6;\"><tr><td>{$bedrijfAdres}, {$bedrijfPC}</td></tr>{$telRow}{$emailRow}{$btwRow}</table></td>"
            . "<td style=\"background:#1A3557;padding:28px 40px 24px 40px;vertical-align:middle;text-align:right;\"><div style=\"font-size:30px;font-weight:bold;color:#ffffff;text-transform:uppercase;letter-spacing:1px;\">{$typeLabel}</div><div style=\"font-size:14px;color:#9bbfd9;margin-top:4px;\">{$docNumber}</div><div style=\"margin-top:10px;display:inline-block;background:#ffffff;color:#1A3557;font-weight:bold;font-size:10px;padding:4px 12px;border-radius:3px;text-transform:uppercase;letter-spacing:0.5px;\">{$issueDate}</div></td>"
            . '</tr><tr><td colspan="2" style="background:#2563EB;height:4px;padding:0;"></td></tr></table>'
            . '<div class="page-wrap">'
            . '<table style="width:100%;border-collapse:collapse;margin-top:30px;margin-bottom:30px;"><tr>'
            . "<td style=\"vertical-align:top;width:55%;padding-right:30px;\"><div style=\"font-size:9px;color:#888;text-transform:uppercase;letter-spacing:0.8px;margin-bottom:8px;border-bottom:1px solid #e2e8f0;padding-bottom:4px;\">Factuuradres</div><table style=\"border-collapse:collapse;\"><tr><td style=\"font-weight:bold;font-size:13px;color:#1A3557;padding-bottom:4px;\">{$klantNaam}</td></tr><tr><td style=\"color:#555;\">{$klantAdres}</td></tr><tr><td style=\"color:#555;\">{$klantPostcode} {$klantStad}</td></tr>{$btwKlantHtml}</table></td>"
            . "<td style=\"vertical-align:top;\"><div style=\"font-size:9px;color:#888;text-transform:uppercase;letter-spacing:0.8px;margin-bottom:8px;border-bottom:1px solid #e2e8f0;padding-bottom:4px;\">Documentgegevens</div><table style=\"border-collapse:collapse;\"><tr><td style=\"padding:0 24px 0 0;vertical-align:top;\"><div style=\"font-size:9px;color:#888;text-transform:uppercase;letter-spacing:0.8px;margin-bottom:3px;\">Datum</div><div style=\"font-weight:bold;font-size:12px;\">{$issueDate}</div></td>{$dueDateMetaRow}<td style=\"padding:0;vertical-align:top;\"><div style=\"font-size:9px;color:#888;text-transform:uppercase;letter-spacing:0.8px;margin-bottom:3px;\">Nummer</div><div style=\"font-weight:bold;font-size:12px;color:#1A3557;\">{$docNumber}</div></td></tr></table></td>"
            . '</tr></table>'
            . '<table style="width:100%;border-collapse:collapse;margin-bottom:0;"><thead><tr>'
            . '<th style="background:#1A3557;color:#fff;padding:10px 12px;text-align:left;font-size:9px;text-transform:uppercase;letter-spacing:0.8px;font-weight:bold;">Omschrijving</th>'
            . '<th style="background:#1A3557;color:#fff;padding:10px 12px;text-align:center;font-size:9px;text-transform:uppercase;letter-spacing:0.8px;font-weight:bold;width:60px;">Aantal</th>'
            . '<th style="background:#1A3557;color:#fff;padding:10px 12px;text-align:right;font-size:9px;text-transform:uppercase;letter-spacing:0.8px;font-weight:bold;width:90px;">Eenheidsprijs</th>'
            . '<th style="background:#1A3557;color:#fff;padding:10px 12px;text-align:center;font-size:9px;text-transform:uppercase;letter-spacing:0.8px;font-weight:bold;width:50px;">BTW</th>'
            . '<th style="background:#1A3557;color:#fff;padding:10px 12px;text-align:right;font-size:9px;text-transform:uppercase;letter-spacing:0.8px;font-weight:bold;width:90px;">Totaal</th>'
            . "</tr></thead><tbody>{$linesHtml}</tbody></table>"
            . "<table style=\"width:100%;border-collapse:collapse;margin-top:0;margin-bottom:30px;\"><tr><td style=\"width:55%;\"></td><td style=\"vertical-align:top;padding-top:16px;\"><table style=\"width:100%;border-collapse:collapse;\"><tr><td style=\"padding:5px 12px 5px 0;color:#555;\">Subtotaal</td><td style=\"padding:5px 0;text-align:right;color:#333;\">&euro;&nbsp;{$subtotal}</td></tr><tr><td style=\"padding:5px 12px 5px 0;color:#555;border-bottom:1px solid #e2e8f0;\">BTW</td><td style=\"padding:5px 0;text-align:right;color:#333;border-bottom:1px solid #e2e8f0;\">&euro;&nbsp;{$vatAmount}</td></tr><tr><td style=\"padding:10px 12px 6px 0;font-size:15px;font-weight:bold;color:#1A3557;\">Totaal</td><td style=\"padding:10px 0 6px 0;text-align:right;font-size:15px;font-weight:bold;color:#1A3557;\">&euro;&nbsp;{$total}</td></tr></table></td></tr></table>"
            . $paymentBox
            . $notesHtml
            . "<table style=\"width:100%;border-collapse:collapse;margin-top:40px;\"><tr><td style=\"border-top:1px solid #e2e8f0;padding-top:12px;text-align:center;font-size:9px;color:#aaa;line-height:1.6;\">{$bedrijfNaam}{$rvFooter}<br>{$bedrijfAdres} &mdash; {$bedrijfPC}{$btwFooter}{$ibanFooter}</td></tr></table>"
            . '</div></body></html>';
    }
}
