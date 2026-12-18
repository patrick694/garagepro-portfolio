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
        'unit_price', 'vat_percentage', 'from_stock', 'stock_item_id',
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
            $line = $this->getRepo()->findById($lineId);
            if (!$line) {
                return $this->notFound('Werkorderlijn niet gevonden');
            }
            if (($line['type'] ?? '') !== 'onderdeel') {
                return $this->error('Alleen onderdeel-regels kunnen uit voorraad', 'VALIDATION_ERROR', [], 422);
            }
            if ((int)($line['from_stock'] ?? 0) === 1) {
                return $this->success(['line_id' => $lineId, 'from_stock' => 1, 'stock_result' => 'Al afgeboekt (idempotent)']);
            }
            $data = $this->getRequest()->getJson();
            $stockId = (int)($data['stock_item_id'] ?? $line['stock_item_id'] ?? 0);
            $partCode = (string)($data['part_code'] ?? '');
            $stock = null;
            if ($stockId > 0) {
                $stock = \GaragePro\Core\Database::fetchOne('SELECT * FROM stock_items WHERE id = ?', [$stockId]);
            } elseif ($partCode !== '') {
                $stock = (new \GaragePro\Services\StockService())->findByPartCode($partCode);
            } else {
                // Alleen exacte part_code-match op omschrijving, geen vrije-tekst gok
                $stock = (new \GaragePro\Services\StockService())->findByPartCode((string)$line['description']);
            }
            if (!$stock) {
                return $this->error('Geen voorraaditem gekoppeld (stock_item_id/part_code vereist)', 'VALIDATION_ERROR', [], 422);
            }
            $qty = max(1, (int)round((float)($line['quantity'] ?? 1)));
            \GaragePro\Core\Database::beginTransaction();
            try {
                $claim = \GaragePro\Core\Database::execute(
                    'UPDATE workorder_lines SET from_stock = 1, stock_item_id = ? WHERE id = ? AND from_stock = 0',
                    [(int)$stock['id'], $lineId]
                );
                if ($claim->rowCount() === 0) {
                    \GaragePro\Core\Database::rollback();
                    return $this->success(['line_id' => $lineId, 'from_stock' => 1, 'stock_result' => 'Al afgeboekt (idempotent)']);
                }
                $ok = (new \GaragePro\Services\StockService())->decrementQuantity((string)$stock['part_code'], $qty);
                if (!$ok) {
                    \GaragePro\Core\Database::rollback();
                    return $this->error('Onvoldoende voorraad', 'VALIDATION_ERROR', [], 422);
                }
                \GaragePro\Core\Database::commit();
            } catch (\Throwable $e) {
                \GaragePro\Core\Database::rollback();
                throw $e;
            }
            return $this->success(['line_id' => $lineId, 'from_stock' => 1, 'stock_result' => 'Voorraad verminderd met ' . $qty . ' stuks']);
        } catch (\GaragePro\Exceptions\AuthorizationException $e) {
            throw $e;
        } catch (\Exception $e) {
            return $this->handleInternalError('WorkorderLine markFromStock error', $e);
        }
    }
}
