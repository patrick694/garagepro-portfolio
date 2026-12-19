<?php

declare(strict_types=1);

namespace GaragePro\Services\Invoice;

/**
 * InvoiceEmailRenderer — Genereert de email-body (plain-text + HTML) voor facturen.
 */
class InvoiceEmailRenderer
{
    public function getTypeLabel(string $type): string
    {
        return match ($type) {
            'offerte'    => 'Offerte',
            'creditnota' => 'Creditnota',
            default      => 'Factuur',
        };
    }

    public function buildEmailText(array $invoice, array $bedrijf, string $typeLabel, ?string $customMessage): string
    {
        $docNumber = $invoice['invoice_number'] ?? '';
        $klantNaam = $this->getCustomerDisplayName($invoice['customer'] ?? []);
        $total     = number_format((float)($invoice['total'] ?? 0), 2, ',', '.');
        $dueDate   = !empty($invoice['due_date']) ? date('d/m/Y', strtotime($invoice['due_date'])) : '';

        $text = "Beste {$klantNaam},\n\n";

        if ($customMessage) {
            $text .= "{$customMessage}\n\n";
        }

        $text .= "In bijlage vindt u {$typeLabel} {$docNumber}.\n\n";
        $text .= "Bedrag: \xe2\x82\xac {$total}\n";

        if ($dueDate && $typeLabel === 'Factuur') {
            $text .= "Vervaldatum: {$dueDate}\n";
        }

        if ($typeLabel === 'Factuur' && !empty($bedrijf['iban'])) {
            $text .= "\nGelieve te betalen op rekeningnummer: {$bedrijf['iban']}\n";
            $text .= "Met vermelding van: {$docNumber}\n";
        }

        $text .= "\nMet vriendelijke groeten,\n";
        $text .= "{$bedrijf['naam']}\n";

        if (!empty($bedrijf['tel'])) {
            $text .= "Tel: {$bedrijf['tel']}\n";
        }
        if (!empty($bedrijf['email'])) {
            $text .= "Email: {$bedrijf['email']}\n";
        }

        return $text;
    }

    public function buildEmailHtml(array $invoice, array $bedrijf, string $typeLabel, ?string $customMessage): string
    {
        $docNumber   = \GaragePro\Utils\Html::e($invoice['invoice_number'] ?? '');
        $klantNaam   = \GaragePro\Utils\Html::e($this->getCustomerDisplayName($invoice['customer'] ?? []));
        $total       = number_format((float)($invoice['total'] ?? 0), 2, ',', '.');
        $dueDate     = !empty($invoice['due_date']) ? date('d/m/Y', strtotime($invoice['due_date'])) : '';
        $bedrijfNaam = \GaragePro\Utils\Html::e($bedrijf['naam']);

        $customHtml = $customMessage
            ? '<p style="margin-bottom:16px;">' . nl2br(\GaragePro\Utils\Html::e($customMessage)) . '</p>'
            : '';

        $paymentInfo = '';
        if ($typeLabel === 'Factuur' && !empty($bedrijf['iban'])) {
            $iban        = \GaragePro\Utils\Html::e($bedrijf['iban']);
            $paymentInfo = '<div style="background:#f0f7ff;border-left:4px solid #2563eb;padding:12px 16px;margin:16px 0;border-radius:4px;">'
                . "<strong>Betalingsgegevens</strong><br>"
                . "Rekeningnummer: <strong>{$iban}</strong><br>"
                . "Mededeling: <strong>{$docNumber}</strong>";
            if ($dueDate) {
                $paymentInfo .= "<br>Vervaldatum: <strong>{$dueDate}</strong>";
            }
            $paymentInfo .= '</div>';
        }

        $telHtml     = !empty($bedrijf['tel'])     ? \GaragePro\Utils\Html::e($bedrijf['tel'])     . '<br>' : '';
        $emailHtml   = !empty($bedrijf['email'])   ? \GaragePro\Utils\Html::e($bedrijf['email'])   . '<br>' : '';
        $websiteHtml = !empty($bedrijf['website']) ? \GaragePro\Utils\Html::e($bedrijf['website'])          : '';
        $btwFooter   = !empty($bedrijf['btw'])     ? \GaragePro\Utils\Html::e($bedrijf['btw'])     . ' | '  : '';
        $adresFooter = \GaragePro\Utils\Html::e($bedrijf['adres'] . ', ' . $bedrijf['postcode'] . ' ' . $bedrijf['stad']);

        return '<!DOCTYPE html><html lang="nl"><head><meta charset="UTF-8"></head>'
            . '<body style="margin:0;padding:0;background:#f5f5f5;font-family:Arial,Helvetica,sans-serif;">'
            . '<div style="max-width:600px;margin:20px auto;background:#ffffff;border-radius:8px;overflow:hidden;box-shadow:0 2px 8px rgba(0,0,0,0.08);">'
            . '<div style="background:#1e3a5f;color:#ffffff;padding:24px 32px;">'
            . "<h1 style=\"margin:0;font-size:20px;font-weight:600;\">{$bedrijfNaam}</h1>"
            . "<p style=\"margin:4px 0 0;font-size:14px;opacity:0.85;\">{$typeLabel} {$docNumber}</p>"
            . '</div>'
            . '<div style="padding:32px;color:#333333;font-size:14px;line-height:1.6;">'
            . "<p>Beste {$klantNaam},</p>"
            . $customHtml
            . "<p>In bijlage vindt u {$typeLabel} <strong>{$docNumber}</strong>.</p>"
            . '<table style="width:100%;border-collapse:collapse;margin:16px 0;"><tr>'
            . '<td style="padding:8px 0;color:#666;">Totaalbedrag:</td>'
            . "<td style=\"padding:8px 0;text-align:right;font-size:18px;font-weight:bold;color:#1e3a5f;\">&euro; {$total}</td>"
            . '</tr></table>'
            . $paymentInfo
            . '<p style="margin-top:24px;">Met vriendelijke groeten,</p>'
            . "<p style=\"margin:4px 0;\"><strong>{$bedrijfNaam}</strong><br>{$telHtml}{$emailHtml}{$websiteHtml}</p>"
            . '</div>'
            . '<div style="background:#f8f9fa;padding:16px 32px;font-size:12px;color:#999;border-top:1px solid #e8e8e8;">'
            . "{$btwFooter}{$adresFooter}"
            . '</div></div></body></html>';
    }

    public function getCustomerDisplayName(array $customer): string
    {
        if (!empty($customer['company_name'])) {
            return $customer['company_name'];
        }
        $parts = array_filter([
            $customer['first_name'] ?? '',
            $customer['name']       ?? '',
        ]);
        return implode(' ', $parts) ?: 'Klant';
    }
}
