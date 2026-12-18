<?php

declare(strict_types=1);

namespace GaragePro\Services;

use GaragePro\Core\Database;
use GaragePro\Core\Logger;

/**
 * WorkorderCostService — Tijdregistratie-sync & kostprijsberekening per werkorder.
 *
 * Features:
 *   1. syncTimeEntries(workorderId) — Aggregeert time_entries naar workorders.actual_hours + actual_cost
 *   2. calculateCost(workorderId)   — Volledige kostprijs: materiaal + arbeid + marge-analyse
 *
 * Tarieven:
 *   - Uurloon facturatie: 60 EUR excl. BTW (21%)
 *   - Onderdelen marge: 10-45% afhankelijk van leverancier/onderdeel
 *   - Intern uurtarief (kostprijs): employee.hourly_rate
 */
class WorkorderCostService
{
    private Logger $logger;

    /** Standaard facturatie-uurtarief excl. BTW */
    private const HOURLY_RATE_INVOICE = 60.00;

    /** BTW percentage */

    public function __construct()
    {
        $this->logger = new Logger();
    }

    // --- 1. TIME ENTRY -> WORKORDER SYNC ---

    /**
     * Aggregeer alle time_entries voor een werkorder en schrijf terug naar
     * workorders.actual_hours en workorders.actual_cost.
     *
     * actual_cost = SUM(time_entry.total_hours x employee.hourly_rate)
     *
     * @return array{actual_hours: float, actual_cost: float, entries: int}
     */
    public function syncTimeEntries(int $workorderId): array
    {
        $result = Database::fetchOne(
            "SELECT 
                COALESCE(SUM(te.total_hours), 0) AS total_hours,
                COALESCE(SUM(te.total_hours * e.hourly_rate), 0) AS total_cost,
                COUNT(te.id) AS entry_count
             FROM time_entries te
             JOIN employees e ON e.id = te.employee_id
             WHERE te.workorder_id = ?
               AND te.status = 'afgerond'",
            [$workorderId]
        );

        $actualHours = round((float)($result['total_hours'] ?? 0), 2);
        $actualCost  = round((float)($result['total_cost'] ?? 0), 2);
        $entryCount  = (int)($result['entry_count'] ?? 0);

        Database::execute(
            "UPDATE workorders SET actual_hours = ?, actual_cost = ?, updated_at = NOW() WHERE id = ?",
            [$actualHours, $actualCost, $workorderId]
        );

        $this->logger->info('TimeEntry sync completed', [
            'workorder_id' => $workorderId,
            'actual_hours' => $actualHours,
            'actual_cost'  => $actualCost,
            'entries'      => $entryCount,
        ]);

        return [
            'actual_hours' => $actualHours,
            'actual_cost'  => $actualCost,
            'entries'      => $entryCount,
        ];
    }

    /**
     * Sync alle werkorders die time_entries hebben. Batch/cron.
     *
     * @return array{synced: int, errors: int}
     */
    public function syncAllTimeEntries(): array
    {
        $workorderIds = Database::fetchAll(
            "SELECT DISTINCT te.workorder_id
             FROM time_entries te
             WHERE te.workorder_id IS NOT NULL
               AND te.status = 'afgerond'"
        );

        $synced = 0;
        $errors = 0;

        foreach ($workorderIds as $row) {
            try {
                $this->syncTimeEntries((int)$row['workorder_id']);
                $synced++;
            } catch (\Exception $e) {
                $this->logger->error('TimeEntry sync failed', [
                    'workorder_id' => $row['workorder_id'],
                    'error' => $e->getMessage(),
                ]);
                $errors++;
            }
        }

        return ['synced' => $synced, 'errors' => $errors];
    }

    // --- 2. KOSTPRIJSBEREKENING ---

    /**
     * Bereken volledige kostprijs en marge-analyse voor een werkorder.
     */
    public function calculateCost(int $workorderId): array
    {
        $wo = Database::fetchOne("SELECT * FROM workorders WHERE id = ?", [$workorderId]);
        if (!$wo) {
            throw new \InvalidArgumentException("Werkorder {$workorderId} niet gevonden");
        }

        // -- Materiaalkosten (onderdelen uit workorder_lines) --
        $materials = Database::fetchAll(
            "SELECT description, quantity, unit_price, vat_percentage, total
             FROM workorder_lines
             WHERE workorder_id = ? AND type = 'onderdeel'",
            [$workorderId]
        );

        $materialCostExcl = 0;
        $materialCostIncl = 0;
        $materialDetails = [];
        foreach ($materials as $m) {
            $lineExcl = round((float)$m['quantity'] * (float)$m['unit_price'], 2);
            $lineIncl = round($lineExcl * (1 + (float)$m['vat_percentage'] / 100), 2);
            $materialCostExcl += $lineExcl;
            $materialCostIncl += $lineIncl;
            $materialDetails[] = [
                'description'    => $m['description'],
                'quantity'       => (float)$m['quantity'],
                'unit_price'     => (float)$m['unit_price'],
                'total_excl'     => $lineExcl,
                'vat_percentage' => (float)$m['vat_percentage'],
                'total_incl'     => $lineIncl,
            ];
        }

        // -- Arbeidskosten (uit workorder_lines type='arbeid') --
        $laborLines = Database::fetchAll(
            "SELECT description, quantity, unit_price, vat_percentage, total
             FROM workorder_lines
             WHERE workorder_id = ? AND type = 'arbeid'",
            [$workorderId]
        );

        $laborCostExcl = 0;
        $laborCostIncl = 0;
        $laborDetails = [];
        foreach ($laborLines as $l) {
            $lineExcl = round((float)$l['quantity'] * (float)$l['unit_price'], 2);
            $lineIncl = round($lineExcl * (1 + (float)$l['vat_percentage'] / 100), 2);
            $laborCostExcl += $lineExcl;
            $laborCostIncl += $lineIncl;
            $laborDetails[] = [
                'description'    => $l['description'],
                'hours'          => (float)$l['quantity'],
                'rate'           => (float)$l['unit_price'],
                'total_excl'     => $lineExcl,
                'vat_percentage' => (float)$l['vat_percentage'],
                'total_incl'     => $lineIncl,
            ];
        }

        // -- Werkelijke arbeidskost (uit time_entries x employee hourly_rate) --
        $timeData = Database::fetchOne(
            "SELECT 
                COALESCE(SUM(te.total_hours), 0) AS actual_hours,
                COALESCE(SUM(te.total_hours * e.hourly_rate), 0) AS actual_labor_cost
             FROM time_entries te
             JOIN employees e ON e.id = te.employee_id
             WHERE te.workorder_id = ?
               AND te.status = 'afgerond'",
            [$workorderId]
        );

        $actualHours     = round((float)($timeData['actual_hours'] ?? 0), 2);
        $actualLaborCost = round((float)($timeData['actual_labor_cost'] ?? 0), 2);

        // -- Factuurbedragen --
        $invoiceData = Database::fetchOne(
            "SELECT 
                COALESCE(SUM(subtotal), 0) AS invoice_excl,
                COALESCE(SUM(total_amount), 0) AS invoice_incl
             FROM invoices
             WHERE workorder_id = ?
               AND payment_status != 'geannuleerd'",
            [$workorderId]
        );

        $invoiceExcl = round((float)($invoiceData['invoice_excl'] ?? 0), 2);
        $invoiceIncl = round((float)($invoiceData['invoice_incl'] ?? 0), 2);

        // -- Totale kostprijs --
        $totalCostExcl = round($materialCostExcl + $actualLaborCost, 2);
        $totalFacExcl  = round($materialCostExcl + $laborCostExcl, 2);

        // -- Marge-analyse --
        $marginAmount  = round($invoiceExcl - $totalCostExcl, 2);
        $marginPercent = $invoiceExcl > 0
            ? round(($marginAmount / $invoiceExcl) * 100, 1)
            : 0;

        $laborMargin = round($laborCostExcl - $actualLaborCost, 2);

        // Update workorders totalen
        Database::execute(
            "UPDATE workorders 
             SET actual_hours = ?,
                 actual_cost = ?,
                 total_cost = ?,
                 updated_at = NOW()
             WHERE id = ?",
            [$actualHours, $actualLaborCost, $totalCostExcl, $workorderId]
        );

        return [
            'workorder_id'     => $workorderId,
            'workorder_number' => $wo['workorder_number'],

            'materiaal' => [
                'items'       => $materialDetails,
                'totaal_excl' => $materialCostExcl,
                'totaal_incl' => $materialCostIncl,
                'aantal'      => count($materialDetails),
            ],

            'arbeid' => [
                'gefactureerd' => [
                    'lines'       => $laborDetails,
                    'totaal_excl' => $laborCostExcl,
                    'totaal_incl' => $laborCostIncl,
                    'uurloon'     => self::HOURLY_RATE_INVOICE,
                ],
                'werkelijk' => [
                    'uren'      => $actualHours,
                    'kostprijs' => $actualLaborCost,
                ],
                'marge' => $laborMargin,
            ],

            'kostprijs' => [
                'materiaal_excl'   => $materialCostExcl,
                'arbeid_werkelijk' => $actualLaborCost,
                'totaal_excl'      => $totalCostExcl,
            ],

            'facturatie' => [
                'totaal_excl'       => $invoiceExcl,
                'totaal_incl'       => $invoiceIncl,
                'totaal_lines_excl' => $totalFacExcl,
            ],

            'marge_analyse' => [
                'bruto_marge'      => $marginAmount,
                'marge_percentage' => $marginPercent,
                'arbeid_marge'     => $laborMargin,
                'status'           => $this->getMarginStatus($marginPercent),
            ],
        ];
    }

    /**
     * Bereken kostprijs-samenvatting voor alle open/recente werkorders.
     */
    public function calculateCostSummary(): array
    {
        $workorders = Database::fetchAll(
            "SELECT w.id, w.workorder_number, w.customer_name, w.status,
                    w.estimated_cost, w.actual_cost, w.total_cost,
                    w.estimated_hours, w.actual_hours,
                    COALESCE(SUM(CASE WHEN wl.type = 'onderdeel' THEN wl.total ELSE 0 END), 0) AS material_total,
                    COALESCE(SUM(CASE WHEN wl.type = 'arbeid' THEN wl.total ELSE 0 END), 0) AS labor_total,
                    COALESCE(i.invoice_total, 0) AS invoice_total
             FROM workorders w
             LEFT JOIN workorder_lines wl ON wl.workorder_id = w.id
             LEFT JOIN (
                 SELECT workorder_id, SUM(subtotal) AS invoice_total
                 FROM invoices WHERE payment_status != 'geannuleerd'
                 GROUP BY workorder_id
             ) i ON i.workorder_id = w.id
             WHERE w.status NOT IN ('CANCELLED')
             GROUP BY w.id
             ORDER BY w.created_at DESC
             LIMIT 100"
        );

        $summary = [];
        $totalMaterial = 0;
        $totalLabor = 0;
        $totalInvoiced = 0;
        $totalMargin = 0;

        foreach ($workorders as $wo) {
            $matCost   = round((float)$wo['material_total'], 2);
            $labCost   = round((float)$wo['labor_total'], 2);
            $invTotal  = round((float)$wo['invoice_total'], 2);
            $actCost   = round((float)($wo['actual_cost'] ?? 0), 2);
            $totalCost = round($matCost + $actCost, 2);
            $margin    = round($invTotal - $totalCost, 2);
            $marginPct = $invTotal > 0 ? round(($margin / $invTotal) * 100, 1) : 0;

            $totalMaterial += $matCost;
            $totalLabor += $actCost;
            $totalInvoiced += $invTotal;
            $totalMargin += $margin;

            $summary[] = [
                'workorder_id'     => (int)$wo['id'],
                'workorder_number' => $wo['workorder_number'],
                'customer_name'    => $wo['customer_name'],
                'status'           => $wo['status'],
                'materiaal_excl'   => $matCost,
                'arbeid_gefact'    => $labCost,
                'arbeid_werkelijk' => $actCost,
                'estimated_hours'  => (float)($wo['estimated_hours'] ?? 0),
                'actual_hours'     => (float)($wo['actual_hours'] ?? 0),
                'gefactureerd'     => $invTotal,
                'kostprijs'        => $totalCost,
                'marge'            => $margin,
                'marge_pct'        => $marginPct,
                'marge_status'     => $this->getMarginStatus($marginPct),
            ];
        }

        return [
            'werkorders' => $summary,
            'totalen' => [
                'materiaal'    => round($totalMaterial, 2),
                'arbeid'       => round($totalLabor, 2),
                'gefactureerd' => round($totalInvoiced, 2),
                'marge'        => round($totalMargin, 2),
                'marge_pct'    => $totalInvoiced > 0
                    ? round(($totalMargin / $totalInvoiced) * 100, 1) : 0,
            ],
            'count' => count($summary),
        ];
    }

    /**
     * Marge-status label op basis van percentage.
     */
    private function getMarginStatus(float $percent): string
    {
        if ($percent >= 30) {
            return 'excellent';
        }
        if ($percent >= 20) {
            return 'goed';
        }
        if ($percent >= 10) {
            return 'acceptabel';
        }
        if ($percent > 0) {
            return 'laag';
        }
        return 'verlies';
    }
}
