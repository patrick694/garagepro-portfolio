<?php

declare(strict_types=1);

namespace GaragePro\Services;

/**
 * EReportingService — voorbereiding op Belgische e-reporting (2028).
 *
 * Dit is bewust een *voorbereidende export* van factuurdata in een
 * gestructureerd formaat (JSON/CSV), géén indiening bij de FOD
 * Financiën en géén claim dat dit het definitieve 2028-formaat is:
 * de technische specificaties daarvan zijn nog niet definitief.
 * De export bevat de velden die voor near-real-time rapportering
 * naar verwachting nodig zijn (factuur-, btw- en Peppol-gegevens),
 * zodat de datahuishouding nu al klopt.
 */
class EReportingService
{
    /** @var string[] */
    public const COLUMNS = [
        'invoice_number', 'type', 'issue_date', 'service_date', 'due_date',
        'supplier_vat', 'supplier_enterprise_number',
        'customer_vat', 'customer_enterprise_number',
        'currency', 'subtotal_excl_vat', 'vat_amount', 'total_incl_vat',
        'vat_breakdown', 'vat_regime', 'structured_reference',
        'payment_status', 'peppol_status', 'peppol_document_id',
        'original_invoice_number', 'archive_hash',
    ];

    /**
     * Bouw één exportrij uit een factuur + lijnen (puur/testbaar).
     *
     * @param array<string, mixed> $invoice incl. customer_vat,
     *        customer_peppol_id, original_invoice_number
     * @param array<int, array<string, mixed>> $lines
     * @param array<string, mixed> $company company_settings-rij
     * @return array<string, mixed>
     */
    public static function row(array $invoice, array $lines, array $company): array
    {
        $regime = (string) ($invoice['vat_regime'] ?? 'standaard');
        $breakdown = BelgianInvoice::taxBreakdown($lines, $regime);
        $customerVat = (string) ($invoice['customer_vat'] ?? '');
        return [
            'invoice_number' => (string) ($invoice['invoice_number'] ?? ''),
            'type' => (string) ($invoice['type'] ?? 'factuur'),
            'issue_date' => $invoice['issue_date'] ?? null,
            'service_date' => $invoice['service_date'] ?? null,
            'due_date' => $invoice['due_date'] ?? null,
            'supplier_vat' => BelgianInvoice::normalizeVat((string) ($company['vat_number'] ?? '')),
            'supplier_enterprise_number' => BelgianInvoice::enterpriseNumber(
                (string) ($company['kbo_number'] ?? $company['vat_number'] ?? '')
            ),
            'customer_vat' => $customerVat !== '' && $customerVat !== '/'
                ? BelgianInvoice::normalizeVat($customerVat) : null,
            'customer_enterprise_number' => BelgianInvoice::enterpriseNumber(
                (string) ($invoice['customer_peppol_id'] ?? $customerVat)
            ),
            'currency' => 'EUR',
            'subtotal_excl_vat' => round((float) ($invoice['subtotal'] ?? 0), 2),
            'vat_amount' => round((float) ($invoice['vat_amount'] ?? 0), 2),
            'total_incl_vat' => round((float) ($invoice['total'] ?? 0), 2),
            'vat_breakdown' => array_map(static fn(array $t): array => [
                'rate' => $t['rate'],
                'taxable_amount' => $t['taxable'],
                'vat_amount' => $t['vat'],
                'category' => $t['category'],
            ], $breakdown),
            'vat_regime' => $regime,
            // GP-006: geen verzonnen OGM voor een concept.
            'structured_reference' => (string) ($invoice['structured_reference'] ?? '')
                ?: ((($invoice['payment_status'] ?? '') !== 'concept')
                    ? BelgianInvoice::structuredReference((int) ($invoice['id'] ?? 0))
                    : ''),
            'payment_status' => (string) ($invoice['payment_status'] ?? ''),
            'peppol_status' => PeppolService::normalizeStatus($invoice['peppol_status'] ?? null),
            'peppol_document_id' => $invoice['peppol_document_id'] ?? null,
            'original_invoice_number' => $invoice['original_invoice_number'] ?? null,
            'archive_hash' => $invoice['archive_hash'] ?? null,
        ];
    }

    /**
     * CSV met dezelfde kolommen; vat_breakdown als JSON in één cel.
     *
     * @param array<int, array<string, mixed>> $rows
     */
    public static function toCsv(array $rows): string
    {
        $csv = "\xEF\xBB\xBF" . implode(';', self::COLUMNS) . "\r\n";
        foreach ($rows as $row) {
            $values = [];
            foreach (self::COLUMNS as $column) {
                $values[] = $row[$column] ?? null;
            }
            $csv .= \GaragePro\Utils\Csv::row($values) . "\r\n";
        }
        return $csv;
    }

    /**
     * Totalen over de export (controle voor boekhouding).
     *
     * @param array<int, array<string, mixed>> $rows
     * @return array<string, mixed>
     */
    public static function totals(array $rows): array
    {
        $subtotal = 0.0;
        $vat = 0.0;
        $total = 0.0;
        foreach ($rows as $row) {
            $sign = ($row['type'] ?? '') === 'creditnota' ? -1 : 1;
            $subtotal += $sign * (float) ($row['subtotal_excl_vat'] ?? 0);
            $vat += $sign * (float) ($row['vat_amount'] ?? 0);
            $total += $sign * (float) ($row['total_incl_vat'] ?? 0);
        }
        return [
            'count' => count($rows),
            'subtotal_excl_vat' => round($subtotal, 2),
            'vat_amount' => round($vat, 2),
            'total_incl_vat' => round($total, 2),
        ];
    }
}
