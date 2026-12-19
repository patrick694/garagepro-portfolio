<?php

declare(strict_types=1);

namespace GaragePro\Controllers;

use GaragePro\Core\Controller;
use GaragePro\Core\Response;
use GaragePro\Core\Database;
use GaragePro\Services\EReportingService;
use GaragePro\Services\OnlineBookingService;
use GaragePro\Services\ReportingService;

/**
 * ReportController — Financiële maandrapportage endpoints
 *
 * GET /api/v1/reports/monthly
 *   ?month=2&year=2026   → specifieke maand (default: laatste 12 maanden)
 *   ?format=csv          → CSV-download in plaats van JSON
 *
 * Toegang: admin + boekhouding (volledige toegang), receptie (lezen).
 * Permissie: report.index (zie Permissions.php)
 */
class ReportController extends Controller
{
    private ReportingService $reporting;

    public function __construct(?\GaragePro\Core\Request $request = null)
    {
        parent::__construct($request);
        $this->reporting = new ReportingService();
    }

    /**
     * GET /api/v1/reports/monthly
     *
     * Query-params (allen optioneel):
     *   month   int 1-12      Specifieke maand
     *   year    int bijv. 2026 Specifiek jaar
     *   format  csv|json       Uitvoerformaat (default: json)
     */
    public function monthly(): Response
    {
        $this->requirePermission('report', 'index');

        $monthParam = $this->request->getQuery('month');
        $yearParam  = $this->request->getQuery('year');
        $formatRaw  = $this->request->getQuery('format', 'json');
        $format     = is_string($formatRaw) ? strtolower($formatRaw) : '';
        if (!in_array($format, ['json', 'csv'], true)) {
            return $this->response->error(
                'Ongeldig formaat — geef json of csv op',
                'VALIDATION_ERROR',
                [],
                422
            );
        }

        $month = null;
        $year  = null;
        if ($monthParam !== null || $yearParam !== null) {
            // "1abc" is geen maand 1: alleen pure cijfers.
            if ($monthParam !== null && (!is_string($monthParam) || !ctype_digit($monthParam))) {
                return $this->response->error('Ongeldige maand — geef 1 t/m 12 op', 'VALIDATION_ERROR', [], 422);
            }
            if ($yearParam !== null && (!is_string($yearParam) || !ctype_digit($yearParam))) {
                return $this->response->error('Ongeldig jaar opgegeven', 'VALIDATION_ERROR', [], 422);
            }
            $month = (int)($monthParam ?? date('n'));
            $year  = (int)($yearParam  ?? date('Y'));

            if ($month < 1 || $month > 12) {
                return $this->response->error('Ongeldige maand — geef 1 t/m 12 op', 'VALIDATION_ERROR', [], 422);
            }
            if ($year < 2000 || $year > (int)date('Y') + 1) {
                return $this->response->error('Ongeldig jaar opgegeven', 'VALIDATION_ERROR', [], 422);
            }
        }

        $data = $this->reporting->getMonthlyFinancialSummary($month, $year);

        // CSV-download
        if ($format === 'csv') {
            $label    = $month ? sprintf('%04d-%02d', $year, $month) : 'laatste-12-maanden';
            $filename = "maandrapportage-{$label}.csv";
            return $this->response->csv($this->reporting->exportToCSV($data), $filename);
        }

        // JSON-response
        $periode = $month ? sprintf('%04d-%02d', $year, $month) : 'laatste-12-maanden';
        return $this->response->success([
            'periode'        => $periode,
            'gegenereerd_op' => date('c'),
            'totaal_rijen'   => count($data),
            'samenvatting'   => $this->buildSummary($data),
            'rijen'          => $data,
        ]);
    }

    /**
     * GET /api/v1/reports/dashboard
     *
     * Gecombineerde KPI-respons voor het dashboard:
     *   omzet_6m, bezetting (werken/wacht), marge_gemiddeld, huidige_maand
     */
    public function dashboard(): Response
    {
        $this->requirePermission('report', 'index');
        $data = $this->reporting->getDashboardKPIs();
        return $this->response->success(array_merge(
            $data,
            ['gegenereerd_op' => date('c')]
        ));
    }

    /**
     * GET /api/v1/reports/e-reporting?from=JJJJ-MM-DD&to=JJJJ-MM-DD&format=json|csv
     *
     * Voorbereiding op Belgische e-reporting (2028): gestructureerde
     * export van uitgegeven facturen/creditnota's. Dit is géén
     * indiening en géén definitief 2028-formaat (specificaties nog
     * niet definitief). Toegang: admin + boekhouding.
     */
    public function eReporting(): Response
    {
        $this->requirePermission('report', 'e_reporting');
        $formatRaw = $this->request->getQuery('format', 'json');
        $format = is_string($formatRaw) ? strtolower($formatRaw) : '';
        if (!in_array($format, ['json', 'csv'], true)) {
            return $this->response->error(
                'Ongeldig formaat — geef json of csv op',
                'VALIDATION_ERROR',
                [],
                422
            );
        }
        $from = $this->request->getQuery('from');
        $to = $this->request->getQuery('to');
        $from = is_string($from) && $from !== '' ? $from : date('Y-01-01');
        $to = is_string($to) && $to !== '' ? $to : date('Y-m-d');
        if (!OnlineBookingService::isValidDate($from) || !OnlineBookingService::isValidDate($to)) {
            return $this->response->error(
                'from/to moeten datums zijn (JJJJ-MM-DD)',
                'VALIDATION_ERROR',
                [],
                422
            );
        }
        if ($from > $to) {
            return $this->response->error(
                'from mag niet na to liggen',
                'VALIDATION_ERROR',
                [],
                422
            );
        }
        $invoices = Database::fetchAll(
            "SELECT i.*, c.vat_number AS customer_vat, c.peppol_id AS customer_peppol_id,
                    o.invoice_number AS original_invoice_number
             FROM invoices i
             LEFT JOIN customers c ON c.id = i.customer_id
             LEFT JOIN invoices o ON o.id = i.original_invoice_id
             WHERE i.issue_date BETWEEN ? AND ?
               AND i.payment_status <> 'concept'
               AND i.invoice_number NOT LIKE 'CONCEPT-%'
               AND i.type IN ('factuur', 'creditnota')
               AND i.deleted_at IS NULL
             ORDER BY i.issue_date ASC, i.invoice_number ASC",
            [$from, $to]
        );
        $company = Database::fetchOne('SELECT * FROM company_settings WHERE id = 1') ?: [];
        $rows = [];
        foreach ($invoices as $invoice) {
            $lines = Database::fetchAll(
                'SELECT description, quantity, unit_price, vat_percentage
                 FROM invoice_lines WHERE invoice_id = ? ORDER BY id',
                [(int) $invoice['id']]
            );
            $rows[] = EReportingService::row($invoice, $lines, $company);
        }
        if ($format === 'csv') {
            return $this->response->csv(
                EReportingService::toCsv($rows),
                "e-reporting-{$from}-{$to}.csv"
            );
        }
        return $this->response->success([
            'from' => $from,
            'to' => $to,
            'generated_at' => date('c'),
            'disclaimer' => 'Voorbereidende export voor e-reporting 2028; '
                . 'geen indiening en geen definitief formaat.',
            'totals' => EReportingService::totals($rows),
            'invoices' => $rows,
        ]);
    }

    // -------------------------------------------------------------------------
    // Private helpers
    // -------------------------------------------------------------------------

    private function buildSummary(array $rows): array
    {
        if (empty($rows)) {
            return [
                'totaal_facturen'       => 0,
                'totaal_omzet_ex_btw'   => '0.00',
                'totaal_btw'            => '0.00',
                'totaal_omzet_incl_btw' => '0.00',
                'totaal_gewerkte_uren'  => '0.00',
            ];
        }

        return [
            'totaal_facturen'       => (int)array_sum(array_column($rows, 'aantal_facturen')),
            'totaal_omzet_ex_btw'   => number_format(array_sum(array_column($rows, 'omzet_ex_btw')), 2, '.', ''),
            'totaal_btw'            => number_format(array_sum(array_column($rows, 'btw_bedrag')), 2, '.', ''),
            'totaal_omzet_incl_btw' => number_format(array_sum(array_column($rows, 'omzet_incl_btw')), 2, '.', ''),
            'totaal_gewerkte_uren'  => number_format(array_sum(array_column($rows, 'totaal_gewerkte_uren')), 2, '.', ''),
        ];
    }
}
