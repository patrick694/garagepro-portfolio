<?php

declare(strict_types=1);

namespace GaragePro\Controllers;

use GaragePro\Core\Controller;
use GaragePro\Core\Response;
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
