<?php

declare(strict_types=1);

namespace GaragePro\Controllers;

use GaragePro\Core\Controller;
use GaragePro\Core\Request;
use GaragePro\Core\Response;
use GaragePro\Services\WorkorderCostService;

/**
 * WorkorderCostController — API endpoints voor kostprijsberekening en tijdsync.
 *
 * GET  /workorders/{id}/cost       — Volledige kostprijs voor één werkorder
 * POST /workorders/{id}/sync-time  — Sync time entries → werkorder
 * GET  /workorders/cost-summary    — Overzicht kostprijs alle werkorders (admin)
 * POST /workorders/sync-all-time   — Sync alle time entries batch (admin)
 */
class WorkorderCostController extends Controller
{
    private WorkorderCostService $costService;

    public function __construct(?Request $request = null)
    {
        parent::__construct($request);
        $this->costService = new WorkorderCostService();
    }

    /**
     * GET /workorders/{id}/cost
     */
    public function cost(int $id): Response
    {
        $this->requirePermission('workorder', 'cost');

        try {
            $result = $this->costService->calculateCost($id);
            return $this->success($result);
        } catch (\InvalidArgumentException $e) {
            return $this->notFound('Werkorder niet gevonden');
        } catch (\Exception $e) {
            $this->logger->error('WorkorderCost error', ['error' => $e->getMessage()]);
            return $this->error('Kostprijsberekening mislukt', 'INTERNAL_ERROR', [], 500);
        }
    }

    /**
     * POST /workorders/{id}/sync-time
     */
    public function syncTime(int $id): Response
    {
        $this->requirePermission('workorder', 'sync_time');

        try {
            $result = $this->costService->syncTimeEntries($id);
            return $this->success([
                'message' => 'Tijdregistratie gesynchroniseerd',
                'data'    => $result,
            ]);
        } catch (\Exception $e) {
            $this->logger->error('WorkorderCost sync error', ['error' => $e->getMessage()]);
            return $this->error('Sync mislukt', 'INTERNAL_ERROR', [], 500);
        }
    }

    /**
     * GET /workorders/cost-summary
     */
    public function summary(): Response
    {
        $this->requirePermission('workorder', 'cost_summary');

        try {
            $result = $this->costService->calculateCostSummary();
            return $this->success($result);
        } catch (\Exception $e) {
            $this->logger->error('WorkorderCost summary error', ['error' => $e->getMessage()]);
            return $this->error('Samenvatting mislukt', 'INTERNAL_ERROR', [], 500);
        }
    }

    /**
     * POST /workorders/sync-all-time
     */
    public function syncAll(): Response
    {
        $this->requirePermission('workorder', 'sync_all_time');

        try {
            $result = $this->costService->syncAllTimeEntries();
            return $this->success([
                'message' => 'Alle werkorders gesynchroniseerd',
                'data'    => $result,
            ]);
        } catch (\Exception $e) {
            $this->logger->error('WorkorderCost syncAll error', ['error' => $e->getMessage()]);
            return $this->error('Batch sync mislukt', 'INTERNAL_ERROR', [], 500);
        }
    }
}
