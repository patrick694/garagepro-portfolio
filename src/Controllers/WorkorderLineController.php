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
    // from_stock is server-side: alleen via POST /{id}/from-stock, dat
    // atomair claimt + voorraad afboekt. Direct zetten omzeilt de afboeking.
    protected array $allowedColumns = [
        'workorder_id', 'type', 'description', 'quantity',
        'unit_price', 'vat_percentage', 'stock_item_id',
    ];

    private const TERMINAL_WO_STATUSES = ['INVOICED', 'CANCELLED', 'DELIVERED'];

    private function workorderStatus(int $workorderId): ?string
    {
        $row = \GaragePro\Core\Database::fetchOne(
            'SELECT status FROM workorders WHERE id = ?',
            [$workorderId]
        );
        return $row ? (string) $row['status'] : null;
    }

    /** Herlees lijn + werkorderstatus onder rij-lock (race-proof). */
    private function lockLine(int $id): ?array
    {
        $line = \GaragePro\Core\Database::fetchOne(
            'SELECT * FROM workorder_lines WHERE id = ? FOR UPDATE',
            [$id]
        );
        if (!$line) {
            return null;
        }
        $wo = \GaragePro\Core\Database::fetchOne(
            'SELECT status FROM workorders WHERE id = ? FOR UPDATE',
            [(int) $line['workorder_id']]
        );
        $line['_wo_status'] = $wo['status'] ?? null;
        return $line;
    }

    private function terminalGuard(int $workorderId): ?\GaragePro\Core\Response
    {
        $status = $this->workorderStatus($workorderId);
        if ($status === null) {
            return $this->error('Werkorder niet gevonden', 'VALIDATION_ERROR', [], 422);
        }
        if (in_array($status, self::TERMINAL_WO_STATUSES, true)) {
            return $this->error(
                "Werkorderregels wijzigen kan niet op een werkorder met status {$status}",
                'VALIDATION_ERROR',
                [],
                422
            );
        }
        return null;
    }

    protected function beforeStoreGuard(array $data): ?\GaragePro\Core\Response
    {
        if (empty($data['workorder_id'])) {
            return $this->error('workorder_id is verplicht', 'VALIDATION_ERROR', [], 422);
        }
        return $this->terminalGuard((int) $data['workorder_id']);
    }

    /**
     * PUT met voorraadcorrectie: hoeveelheid wijzigen op een afgeboekte
     * (from_stock) lijn boekt het verschil bij/af, in één transactie.
     */
    public function update(): \GaragePro\Core\Response
    {
        try {
            $this->requirePermission('workorder_line', 'update');
            $id = (int) $this->getRequest()->getParam('id');
            $data = $this->getRequest()->getJson();
            if ($unknownError = $this->rejectUnknownFields($data)) {
                return $unknownError;
            }
            if ($validationError = $this->validatePayload($data, false)) {
                return $validationError;
            }
            $line = $this->getRepo()->findById($id);
            if (!$line) {
                return $this->notFound('Werkorderlijn niet gevonden');
            }
            if ($guard = $this->terminalGuard((int) $line['workorder_id'])) {
                return $guard;
            }
            if (
                isset($data['workorder_id'])
                && (int) $data['workorder_id'] !== (int) $line['workorder_id']
            ) {
                return $this->error(
                    'Een werkorderlijn kan niet naar een ander werkorder verplaatst worden',
                    'VALIDATION_ERROR',
                    [],
                    422
                );
            }
            unset($data['workorder_id']);

            $fromStock = (int) ($line['from_stock'] ?? 0) === 1;
            if (
                $fromStock && isset($data['stock_item_id'])
                && (int) $data['stock_item_id'] !== (int) ($line['stock_item_id'] ?? 0)
            ) {
                return $this->error(
                    'Voorraaditem van een afgeboekte lijn kan niet gewijzigd worden',
                    'VALIDATION_ERROR',
                    [],
                    422
                );
            }

            \GaragePro\Core\Database::beginTransaction();
            try {
                $locked = $this->lockLine($id);
                if (!$locked) {
                    \GaragePro\Core\Database::rollback();
                    return $this->notFound('Werkorderlijn niet gevonden');
                }
                if (in_array($locked['_wo_status'], self::TERMINAL_WO_STATUSES, true)) {
                    \GaragePro\Core\Database::rollback();
                    return $this->error('Werkorder is afgesloten', 'VALIDATION_ERROR', [], 422);
                }
                $line = $locked;
                $fromStock = (int) ($line['from_stock'] ?? 0) === 1;
                if ($fromStock && isset($data['quantity'])) {
                    $oldQty = max(1, (int) round((float) $line['quantity']));
                    $newQty = max(1, (int) round((float) $data['quantity']));
                    $delta = $newQty - $oldQty;
                    if ($delta !== 0) {
                        $stock = \GaragePro\Core\Database::fetchOne(
                            'SELECT part_code FROM stock_items WHERE id = ?',
                            [(int) $line['stock_item_id']]
                        );
                        if (!$stock) {
                            \GaragePro\Core\Database::rollback();
                            return $this->error(
                                'Gekoppeld voorraaditem niet gevonden',
                                'VALIDATION_ERROR',
                                [],
                                422
                            );
                        }
                        $svc = new \GaragePro\Services\StockService();
                        $ok = $delta > 0
                            ? $svc->decrementQuantity((string) $stock['part_code'], $delta)
                            : $svc->incrementQuantity((string) $stock['part_code'], -$delta);
                        if (!$ok) {
                            \GaragePro\Core\Database::rollback();
                            return $this->error('Onvoldoende voorraad', 'VALIDATION_ERROR', [], 422);
                        }
                    }
                }
                if ($data !== []) {
                    $this->getRepo()->updateRecord($id, $data);
                }
                \GaragePro\Core\Database::commit();
            } catch (\Throwable $e) {
                \GaragePro\Core\Database::rollback();
                throw $e;
            }
            return $this->success(['id' => $id, 'message' => 'Werkorderlijn bijgewerkt']);
        } catch (\GaragePro\Exceptions\AuthorizationException $e) {
            throw $e;
        } catch (\Exception $e) {
            return $this->handleInternalError('WorkorderLine update error', $e);
        }
    }

    /** DELETE: afgeboekte lijn geeft voorraad terug, in één transactie. */
    public function destroy(): \GaragePro\Core\Response
    {
        try {
            $this->requirePermission('workorder_line', 'destroy');
            $id = (int) $this->getRequest()->getParam('id');
            $line = $this->getRepo()->findById($id);
            if (!$line) {
                return $this->notFound('Werkorderlijn niet gevonden');
            }
            if ($guard = $this->terminalGuard((int) $line['workorder_id'])) {
                return $guard;
            }
            \GaragePro\Core\Database::beginTransaction();
            try {
                $locked = $this->lockLine($id);
                if (!$locked) {
                    // Parallel al verwijderd: geen tweede terugboeking.
                    \GaragePro\Core\Database::rollback();
                    return $this->notFound('Werkorderlijn niet gevonden');
                }
                if (in_array($locked['_wo_status'], self::TERMINAL_WO_STATUSES, true)) {
                    \GaragePro\Core\Database::rollback();
                    return $this->error('Werkorder is afgesloten', 'VALIDATION_ERROR', [], 422);
                }
                $line = $locked;
                if ((int) ($line['from_stock'] ?? 0) === 1 && !empty($line['stock_item_id'])) {
                    $stock = \GaragePro\Core\Database::fetchOne(
                        'SELECT part_code FROM stock_items WHERE id = ?',
                        [(int) $line['stock_item_id']]
                    );
                    if (!$stock) {
                        throw new \RuntimeException('Gekoppeld voorraaditem niet gevonden');
                    }
                    $qty = max(1, (int) round((float) $line['quantity']));
                    $ok = (new \GaragePro\Services\StockService())
                        ->incrementQuantity((string) $stock['part_code'], $qty);
                    if (!$ok) {
                        // Lijn niet verwijderen als de voorraad niet
                        // teruggeboekt kon worden (transactie rolt terug).
                        throw new \RuntimeException('Voorraad terugboeken mislukt');
                    }
                }
                $this->getRepo()->deleteRecord($id);
                \GaragePro\Core\Database::commit();
            } catch (\Throwable $e) {
                \GaragePro\Core\Database::rollback();
                throw $e;
            }
            return $this->success(['message' => 'Werkorderlijn verwijderd']);
        } catch (\GaragePro\Exceptions\AuthorizationException $e) {
            throw $e;
        } catch (\Exception $e) {
            return $this->handleInternalError('WorkorderLine destroy error', $e);
        }
    }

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
            if ($guard = $this->terminalGuard((int) $line['workorder_id'])) {
                return $guard;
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
