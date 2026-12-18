<?php

declare(strict_types=1);

namespace GaragePro\Controllers;

use GaragePro\Validators\WorkorderLineValidator;

class WorkorderLineController extends ResourceController
{
    protected string $table = 'workorder_lines';
    protected ?string $validatorClass = WorkorderLineValidator::class;
    protected string $entityName = 'Werkorderlijn';
    protected string $resourceName = 'workorder_line';
    protected array $filterableColumns = ['workorder_id', 'type'];
    protected array $searchColumns = ['description'];
    protected array $allowedColumns = [
        'workorder_id', 'type', 'description', 'quantity',
        'unit_price', 'vat_percentage', 'from_stock',
    ];

    // ──────────────────────────────────────────────────────────────────────────
    // POST /api/v1/workorder-lines/{id}/from-stock
    //
    // Markeert de lijn als "uit eigen voorraad" (from_stock=1) en probeert
    // de stock te verminderen o.b.v. de omschrijving van de lijn.
    // Als er geen stock-match is, wordt toch succesvol teruggekeerd;
    // de flag is primair een planningsindicator.
    // ──────────────────────────────────────────────────────────────────────────
    public function fromStock(): \GaragePro\Core\Response
    {
        try {
            $this->requirePermission('workorder_line', 'update');

            $lineId = (int)$this->getRequest()->getParam('id');
            if ($lineId <= 0) {
                return $this->error('Ongeldig lijn-ID', 'VALIDATION_ERROR', [], 422);
            }

            $repo = $this->getRepo();
            $line = $repo->findById($lineId);
            if (!$line) {
                return $this->notFound('Werkorderlijn niet gevonden');
            }

            if (($line['type'] ?? '') !== 'onderdeel') {
                return $this->error(
                    'Alleen onderdeel-regels kunnen als eigen voorraad worden gemarkeerd',
                    'VALIDATION_ERROR',
                    [],
                    422
                );
            }

            // Zet flag
            $line['from_stock'] = 1;
            $repo->updateRecord($lineId, $line);

            // Poging tot stock-vermindering via omschrijving
            $stockResult = 'Geen stock-item gevonden op omschrijving (log handmatig)';
            try {
                $stockService = new \GaragePro\Services\StockService();
                $qty = max(1, (int)round((float)($line['quantity'] ?? 1)));
                $ok  = $stockService->decrementQuantity($line['description'], $qty);
                if ($ok) {
                    $stockResult = 'Voorraad verminderd met ' . $qty . ' stuks';
                }
            } catch (\Exception $se) {
                $stockResult = 'Stock niet bijgewerkt (zie logs)';
                $this->logger->error('Stock decrement failed', ['error' => $se->getMessage()]);
            }

            return $this->success([
                'line_id'      => $lineId,
                'from_stock'   => 1,
                'stock_result' => $stockResult,
            ]);
        } catch (\GaragePro\Exceptions\AuthorizationException $e) {
            throw $e;
        } catch (\Exception $e) {
            return $this->handleInternalError('WorkorderLine markFromStock error', $e);
        }
    }
}
