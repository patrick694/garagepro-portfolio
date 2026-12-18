<?php

declare(strict_types=1);

namespace GaragePro\Controllers;

use GaragePro\Validators\StockValidator;
use GaragePro\Core\Response;

class StockController extends ResourceController
{
    protected string $table = 'stock_items';
    protected string $entityName = 'Artikel';
    protected string $resourceName = 'stock';
    protected ?string $validatorClass = StockValidator::class;
    protected array $filterableColumns = ['category', 'supplier_id', 'is_active'];
    protected array $searchColumns = ['part_code', 'part_number', 'part_name', 'ean', 'category', 'location'];
    protected array $allowedColumns = [
        'part_code', 'part_number', 'part_name', 'ean', 'category', 'supplier_id',
        'unit_cost', 'purchase_price', 'sell_price', 'vat_percentage',
        'quantity', 'quantity_in_stock', 'minimum_quantity', 'minimum_stock',
        'reorder_quantity', 'location', 'is_active',
    ];

    public function store(): Response
    {
        try {
            $this->requirePermission($this->resourceName, 'store');
            $data = $this->getRequest()->getJson();
            if ($unknownError = $this->rejectUnknownFields($data)) {
                return $unknownError;
            }

            $validator = new StockValidator(true);
            if (!$validator->validate($data)) {
                return $this->error('Validatie mislukt', 'VALIDATION_ERROR', $validator->getErrors(), 422);
            }

            $id = $this->getRepo()->create($data);
            return $this->success(['id' => $id], 201);
        } catch (\GaragePro\Exceptions\AuthenticationException $e) {
            return $this->error($e->getMessage(), 'AUTH_ERROR', [], 401);
        } catch (\GaragePro\Exceptions\AuthorizationException $e) {
            throw $e;
        } catch (\Exception $e) {
            return $this->handleInternalError("{$this->entityName} store error", $e);
        }
    }

    public function update(): Response
    {
        try {
            $this->requirePermission($this->resourceName, 'update');
            $id = (int)$this->getRequest()->getParam('id');
            $data = $this->getRequest()->getJson();
            if ($unknownError = $this->rejectUnknownFields($data)) {
                return $unknownError;
            }

            $validator = new StockValidator(false);
            if (!$validator->validate($data)) {
                return $this->error('Validatie mislukt', 'VALIDATION_ERROR', $validator->getErrors(), 422);
            }

            if (!$this->getRepo()->findById($id)) {
                return $this->notFound("{$this->entityName} niet gevonden");
            }
            if ($data === []) {
                return $this->error('Geen velden om bij te werken', 'VALIDATION_ERROR', [], 422);
            }
            $this->getRepo()->updateRecord($id, $data);
            return $this->success(['id' => $id]);
        } catch (\GaragePro\Exceptions\AuthenticationException $e) {
            return $this->error($e->getMessage(), 'AUTH_ERROR', [], 401);
        } catch (\GaragePro\Exceptions\AuthorizationException $e) {
            throw $e;
        } catch (\Exception $e) {
            return $this->handleInternalError("{$this->entityName} update error", $e);
        }
    }
}
