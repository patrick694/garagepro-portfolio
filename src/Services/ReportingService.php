<?php

declare(strict_types=1);

namespace GaragePro\Services;

use GaragePro\Core\Database;

/**
 * ReportingService — Financiële en operationele rapportages
 *
 * Primaire methoden:
 *   getMonthlyFinancialSummary($month, $year)  — Maandoverzicht omzet/BTW/uren
 *   exportToCSV(array $data)                    — CSV-string voor download
 *
 * Testbaarheid: protected fetchRows() kan worden overschreven in tests.
 */
class ReportingService
{
    /**
     * Maandelijks financieel overzicht.
     *
     * @param  int|null $month  1-12, of null voor de laatste 12 maanden
     * @param  int|null $year   Bijv. 2026, of null
     * @return array<int, array>
     */
    public function getMonthlyFinancialSummary(?int $month = null, ?int $year = null): array
    {
        if ($month !== null && $year !== null) {
            $maandFilter = sprintf('%04d-%02d', $year, $month);
            $sql    = $this->buildMonthQuery(specificMonth: true);
            $params = [':maand_jaar' => $maandFilter];
        } else {
            $sql    = $this->buildMonthQuery(specificMonth: false);
            $params = [];
        }

        $rows = $this->fetchRows($sql, $params);

        return array_map(function (array $row): array {
            return [
                'maand'                 => $row['maand'],
                'maand_label'           => $row['maand_label'],
                'aantal_facturen'       => (int)$row['aantal_facturen'],
                'omzet_ex_btw'          => number_format((float)$row['omzet_ex_btw'], 2, '.', ''),
                'btw_bedrag'            => number_format((float)$row['btw_bedrag'], 2, '.', ''),
                'omzet_incl_btw'        => number_format((float)$row['omzet_incl_btw'], 2, '.', ''),
                'avg_doorlooptijd_uren' => $row['avg_doorlooptijd_uren'] !== null
                    ? number_format((float)$row['avg_doorlooptijd_uren'], 1, '.', '')
                    : null,
                'totaal_gewerkte_uren'  => number_format((float)$row['totaal_gewerkte_uren'], 2, '.', ''),
            ];
        }, $rows);
    }

    /**
     * Exporteer maandrijen naar CSV-string (UTF-8 BOM, puntkomma-gescheiden).
     *
     * @param  array  $data  Resultaat van getMonthlyFinancialSummary()
     * @return string        CSV-inhoud klaar voor download
     */
    public function exportToCSV(array $data): string
    {
        $output = fopen('php://temp', 'r+');
        if ($output === false) {
            return '';
        }

        // UTF-8 BOM voor correcte Excel-weergave (Belgisch/Nederlands)
        fwrite($output, "\xEF\xBB\xBF");

        fputcsv($output, [
            'Maand',
            'Maand (label)',
            'Aantal facturen',
            'Omzet excl. BTW (EUR)',
            'BTW bedrag (EUR)',
            'Omzet incl. BTW (EUR)',
            'Gem. doorlooptijd (uren)',
            'Totaal gewerkte uren',
        ], separator: ';', escape: '');

        foreach ($data as $row) {
            fputcsv($output, array_map(
                static fn(mixed $v): string => \GaragePro\Utils\Csv::neutralize($v),
                [
                $row['maand']                ?? '',
                $row['maand_label']          ?? '',
                $row['aantal_facturen']      ?? 0,
                $row['omzet_ex_btw']         ?? '0.00',
                $row['btw_bedrag']           ?? '0.00',
                $row['omzet_incl_btw']       ?? '0.00',
                $row['avg_doorlooptijd_uren'] ?? '',
                $row['totaal_gewerkte_uren'] ?? '0.00',
                ]
            ), separator: ';', escape: '');
        }

        rewind($output);
        $csv = stream_get_contents($output);
        fclose($output);

        return (string) $csv;
    }

    // -------------------------------------------------------------------------
    // Protected — overridable in unit tests via anonymous subclass
    // -------------------------------------------------------------------------

    /**
     * Voer een SELECT-query uit en retourneer alle rijen.
     * Protected zodat tests via anonymous subklasse kunnen injecteren.
     */
    protected function fetchRows(string $sql, array $params = []): array
    {
        return Database::fetchAll($sql, $params);
    }

    // -------------------------------------------------------------------------
    // Private SQL builders
    // -------------------------------------------------------------------------

    /**
     * Maandrapportage SQL (MySQL-dialect).
     *
     * Doorlooptijd: TIMESTAMPDIFF(HOUR, eerste event, COMPLETED/INVOICED)
     *   via workorder_status_history.created_at (migration_v17).
     * Gewerkte uren: SUM(time_entries.total_hours) per werkorder.
     * Omzet: SUM(invoice_lines.quantity x unit_price).
     *
     * Filter: type='factuur' (geen offertes/creditnota's).
     */
    private function buildMonthQuery(bool $specificMonth): string
    {
        $where = $specificMonth
            ? "WHERE DATE_FORMAT(i.issue_date, '%Y-%m') = :maand_jaar\n               AND i.type = 'factuur'"
            : "WHERE i.issue_date >= DATE_FORMAT(DATE_SUB(CURDATE(), INTERVAL 12 MONTH), '%Y-%m-01')\n               AND i.type = 'factuur'";

        return "
            SELECT
                DATE_FORMAT(i.issue_date, '%Y-%m-01')       AS maand,
                DATE_FORMAT(i.issue_date, '%Y-%m')           AS maand_label,
                COUNT(DISTINCT i.id)                          AS aantal_facturen,
                COALESCE(SUM(i.subtotal), 0)
                                                              AS omzet_ex_btw,
                COALESCE(SUM(i.vat_amount), 0)
                                                              AS btw_bedrag,
                COALESCE(SUM(i.total), 0)
                                                              AS omzet_incl_btw,
                AVG(
                    TIMESTAMPDIFF(
                        HOUR,
                        (SELECT MIN(h1.created_at) FROM workorder_status_history h1 WHERE h1.workorder_id = w.id),
                        (SELECT MIN(h2.created_at) FROM workorder_status_history h2 WHERE h2.workorder_id = w.id AND h2.to_status IN ('COMPLETED', 'INVOICED'))
                    )
                )                                             AS avg_doorlooptijd_uren,
                COALESCE(SUM(te_agg.totaal_uren), 0)          AS totaal_gewerkte_uren
            FROM invoices i
            LEFT JOIN workorders w ON w.id = i.workorder_id
            LEFT JOIN (
                SELECT workorder_id, SUM(total_hours) AS totaal_uren
                FROM time_entries
                GROUP BY workorder_id
            ) te_agg ON te_agg.workorder_id = w.id
            {$where}
            GROUP BY DATE_FORMAT(i.issue_date, '%Y-%m-01')
            ORDER BY maand DESC
        ";
    }

    // ── Dashboard KPIs (gecombineerde endpoint) ────────────────────────────

    /**
     * Geef alle data terug die het dashboard in één call nodig heeft.
     *
     * Bevat:
     *   - omzet_6m       : omzet incl. BTW per maand (laatste 6 maanden, oud→nieuw)
     *   - bezetting      : actieve WO's gegroepeerd in werken/wacht/overig
     *   - marge_gemiddeld: gemiddeld margepercentage (laatste 50 afgewerkte WO's)
     *   - huidige_maand  : maandrapportage rij voor de lopende maand
     */
    public function getDashboardKPIs(): array
    {
        // 1. Omzet laatste 6 maanden (API geeft oud→nieuw terug na reverse)
        $rawMonths  = $this->getMonthlyFinancialSummary();
        $byMonth    = [];
        foreach ($rawMonths as $row) {
            $byMonth[$row['maand']] = $row;
        }
        $omzet6m = [];
        for ($i = 5; $i >= 0; $i--) {
            $key = date('Y-m-01', strtotime("-{$i} months"));
            $omzet6m[] = $byMonth[$key] ?? [
                'maand' => $key,
                'maand_label' => date('Y-m', (int) strtotime($key)),
                'aantal_facturen' => 0,
                'omzet_ex_btw' => 0,
                'btw_bedrag' => 0,
                'omzet_incl_btw' => 0, 'avg_doorlooptijd_uren' => null, 'totaal_gewerkte_uren' => 0,
            ];
        }

        // 2. Werkplaats bezetting — actieve werkorders per status
        $rows = $this->fetchRows("
            SELECT status, COUNT(*) AS aantal
            FROM workorders
            WHERE status NOT IN(
                'COMPLETED','INVOICED','CANCELLED',
                'GEFACTUREERD','BETAALD','GEANNULEERD','VERVALLEN','AFGELEVERD','KLAAR'
            )
            GROUP BY status
        ");
        $werkenKeys = ['WERKEN_GESTART','IN_PROGRESS','DIAGNOSE','VERDER_WERKEN',
                       'ONDERDELEN_ONTVANGEN','KWALITEITSCONTROLE','AFGEWERKT'];
        $wachtKeys  = ['WACHT_ONDERDELEN','WACHT_GOEDKEURING','BESTELLEN',
                       'ONDERDELEN_BIJ_BESTELLEN','WERKEN_IN_PAUZE','BIJKOMENDE_DIAGNOSE',
                       'WAITING_PARTS','WAITING_APPROVAL'];
        $werken = $wacht = $overig = 0;
        foreach ($rows as $row) {
            $n = (int)$row['aantal'];
            if (in_array($row['status'], $werkenKeys, true)) {
                $werken += $n;
            } elseif (in_array($row['status'], $wachtKeys, true)) {
                $wacht  += $n;
            } else {
                $overig += $n;
            }
        }

        // 3. Gemiddelde bruto-marge (laatste 50 afgewerkte orders)
        $marges      = $this->getMarginByWorkorder(50);
        $margeValues = array_filter(
            array_column($marges, 'marge_percentage'),
            fn($v) => $v !== null && $v !== ''
        );
        $margeGem = count($margeValues) > 0
            ? round(array_sum($margeValues) / count($margeValues), 1)
            : null;

        // 4. Huidige maand
        $huidigeMaand = $this->getMonthlyFinancialSummary((int)date('n'), (int)date('Y'));

        return [
            'omzet_6m'        => $omzet6m,
            'bezetting'       => ['werken' => $werken, 'wacht' => $wacht, 'overig' => $overig],
            'marge_gemiddeld' => $margeGem,
            'huidige_maand'   => $huidigeMaand[0] ?? null,
        ];
    }

    // ── Marge-bewaker ──────────────────────────────────────────────────────

    /**
     * Bereken de bruto-marge per werkorder (verkoop vs. inkoop).
     *
     * Hiervoor zijn vereist (migration_v20):
     *   - workorder_lines  (verkoopregels met price_unit)
     *   - orders + order_items (inkoopregels met unit_price + received_quantity)
     *
     * @param  int|null $limit  Max aantal werkorders (default 100)
     * @return array   [['werkorder_id', 'workorder_number', 'verkoop_totaal',
     *                    'inkoop_totaal', 'bruto_marge', 'marge_percentage'], ...]
     */
    public function getMarginByWorkorder(?int $limit = 100): array
    {
        $sql = "
            SELECT
                w.id                                                          AS werkorder_id,
                w.workorder_number,
                w.status,
                COALESCE(SUM(wl.unit_price * wl.quantity), 0)                AS verkoop_totaal,
                COALESCE(SUM(oi.unit_price * oi.received_quantity), 0)       AS inkoop_totaal,
                COALESCE(SUM(wl.unit_price * wl.quantity), 0)
                    - COALESCE(SUM(oi.unit_price * oi.received_quantity), 0) AS bruto_marge,
                CASE
                    WHEN COALESCE(SUM(wl.unit_price * wl.quantity), 0) = 0 THEN NULL
                    ELSE ROUND(
                        (
                            COALESCE(SUM(wl.unit_price * wl.quantity), 0)
                            - COALESCE(SUM(oi.unit_price * oi.received_quantity), 0)
                        ) / COALESCE(SUM(wl.unit_price * wl.quantity), 1) * 100
                    , 2)
                END                                                           AS marge_percentage
            FROM workorders w
            LEFT JOIN workorder_lines wl ON wl.workorder_id = w.id
            LEFT JOIN orders o           ON o.workorder_id  = w.id
            LEFT JOIN order_items oi     ON oi.order_id     = o.id
                                        AND oi.received_quantity > 0
            WHERE w.status IN ('COMPLETED', 'INVOICED')
            GROUP BY w.id, w.workorder_number, w.status
            ORDER BY bruto_marge ASC
            LIMIT ?
        ";

        return $this->fetchRows($sql, [$limit ?? 100]);
    }
}
