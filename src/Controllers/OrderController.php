<?php

declare(strict_types=1);

namespace GaragePro\Controllers;

use GaragePro\Core\Controller;
use GaragePro\Core\Response;
use GaragePro\Services\OrderService;
use GaragePro\Exceptions\ValidationException;
use GaragePro\Exceptions\ResourceNotFoundException;

/**
 * Order Controller — V2
 */
class OrderController extends Controller
{
    /** Inkoopbedragen: niet voor monteur. */
    private const SENSITIVE = [
        'subtotal' => ['receptie', 'boekhouding'],
        'vat_amount' => ['receptie', 'boekhouding'],
        'total_price' => ['receptie', 'boekhouding'],
        'unit_price' => ['receptie', 'boekhouding'],
    ];

    private OrderService $service;

    public function __construct(?\GaragePro\Core\Request $request = null)
    {
        parent::__construct($request);
        $this->service = new OrderService();
    }

    /**
     * GET /api/orders?page=&per_page=&status=&supplier_id=&workorder_id=&search=
     */
    public function index(): Response
    {
        try {
            $this->requirePermission('order', 'index');

            $filters = [];
            if ($status = $this->getRequest()->getQuery('status')) {
                $filters['status'] = $status;
            }
            if ($supplierId = $this->getRequest()->getQuery('supplier_id')) {
                $filters['supplier_id'] = (int)$supplierId;
            }
            if ($workorderId = $this->getRequest()->getQuery('workorder_id')) {
                $filters['workorder_id'] = (int)$workorderId;
            }
            if ($search = $this->getRequest()->getQuery('search')) {
                $filters['search'] = $search;
            }

            if ($this->getRequest()->getQuery('all') === '1') {
                $this->requireRole('admin');
                $data = $this->service->getAllOrders(1, 1000, $filters); // cap, geen ongelimiteerde dump
                $items = $data['data'] ?? [];
                return $this->success(['items' => $items, 'total' => count($items)]);
            }

            // Zelfde grenzen als Controller::getPaginationParams():
            // per_page=0 gaf een deling door nul, negatief/huge een
            // SQL-fout of ongelimiteerde dump.
            $pagination = [
                'page' => min(max(1, (int)($this->getRequest()->getQuery('page') ?? 1)), 1000000),
                'per_page' => min(max(1, (int)($this->getRequest()->getQuery('per_page') ?? 20)), 100),
            ];
            $data = $this->service->getAllOrders($pagination['page'], $pagination['per_page'], $filters);
            foreach (['items', 'data'] as $key) {
                if (isset($data[$key]) && is_array($data[$key])) {
                    $data[$key] = $this->filterRowsForRole($data[$key], self::SENSITIVE);
                }
            }
            return $this->success($data);
        } catch (\GaragePro\Exceptions\AuthorizationException $e) {
            throw $e;
        } catch (\Exception $e) {
            return $this->error('Interne fout', 'INTERNAL_ERROR', [], 500);
        }
    }

    /**
     * GET /api/orders/{id}
     */
    public function show(): Response
    {
        try {
            $this->requirePermission('order', 'show');

            $id = (int)$this->getRequest()->getParam('id');
            $order = $this->service->getOrderById($id);

            if (!$order) {
                return $this->notFound('Bestelling niet gevonden');
            }

            return $this->success(
                $this->filterFieldsForRole($order, self::SENSITIVE)
            );
        } catch (\GaragePro\Exceptions\AuthorizationException $e) {
            throw $e;
        } catch (\Exception $e) {
            return $this->error('Interne fout', 'INTERNAL_ERROR', [], 500);
        }
    }

    /**
     * POST /api/orders
     */
    public function store(): Response
    {
        try {
            $this->requirePermission('order', 'store');
            $data = $this->getRequest()->getJson();
            // Status/nummer/totalen zijn server-side bij aanmaak.
            if (
                $unknownError = $this->unknownFieldsError(
                    $data,
                    [...OrderService::ORDER_UPDATE_ALLOWED, 'items']
                )
            ) {
                return $unknownError;
            }
            foreach (is_array($data['items'] ?? null) ? $data['items'] : [] as $item) {
                if (!is_array($item)) {
                    return $this->error('items moet een array van objecten zijn', 'VALIDATION_ERROR', [], 422);
                }
                if (
                    $unknownError = $this->unknownFieldsError(
                        $item,
                        [...OrderService::ORDER_ITEM_ALLOWED, 'description']
                    )
                ) {
                    return $unknownError;
                }
            }

            $orderId = $this->service->createOrder($data);

            $row = \GaragePro\Core\Database::fetchOne('SELECT * FROM orders WHERE id = ?', [$orderId]);
            return $this->success($row ?? ['id' => $orderId], 201);
        } catch (ValidationException $e) {
            return $this->error($e->getMessage(), 'VALIDATION_ERROR', [], 422);
        } catch (\GaragePro\Exceptions\AuthorizationException $e) {
            throw $e;
        } catch (\Exception $e) {
            return $this->handleInternalError('Order store error', $e);
        }
    }

    /**
     * PUT /api/orders/{id}
     */
    public function update(): Response
    {
        try {
            $this->requirePermission('order', 'update');
            $id = (int)$this->getRequest()->getParam('id');
            $data = $this->getRequest()->getJson();

            $this->service->updateOrder($id, $data);

            return $this->success(['id' => $id, 'message' => 'Bestelling bijgewerkt']);
        } catch (ResourceNotFoundException $e) {
            return $this->notFound($e->getMessage());
        } catch (ValidationException $e) {
            return $this->error($e->getMessage(), 'VALIDATION_ERROR', [], 422);
        } catch (\GaragePro\Exceptions\AuthorizationException $e) {
            throw $e;
        } catch (\Exception $e) {
            return $this->handleInternalError('Order update error', $e);
        }
    }

    /**
     * PATCH /api/orders/{id}/status
     */
    public function updateStatus(): Response
    {
        try {
            $this->requirePermission('order', 'update');
            $id = (int)$this->getRequest()->getParam('id');
            $data = $this->getRequest()->getJson();
            if ($unknownError = $this->unknownFieldsError($data, ['status', 'changed_by', 'notes'])) {
                return $unknownError;
            }
            $status = $data['status'] ?? null;

            if (!$status) {
                return $this->error('Status is verplicht', 'VALIDATION_ERROR', [], 422);
            }

            $changedBy = $data['changed_by'] ?? null;
            $notes = $data['notes'] ?? null;

            $this->service->updateOrderStatus($id, $status, $changedBy, $notes);

            return $this->success(['id' => $id, 'status' => $status]);
        } catch (ResourceNotFoundException $e) {
            return $this->notFound($e->getMessage());
        } catch (ValidationException $e) {
            return $this->error($e->getMessage(), 'VALIDATION_ERROR', [], 422);
        } catch (\GaragePro\Exceptions\AuthorizationException $e) {
            throw $e;
        } catch (\Exception $e) {
            return $this->handleInternalError('Order updateStatus error', $e);
        }
    }

    /**
     * GET /api/orders/{id}/status-history
     */
    public function statusHistory(): Response
    {
        try {
            $this->requirePermission('order', 'show');
            $id = (int)$this->getRequest()->getParam('id');
            $history = $this->service->getStatusHistory($id);

            return $this->success($history);
        } catch (\GaragePro\Exceptions\AuthorizationException $e) {
            throw $e;
        } catch (\Exception $e) {
            return $this->error('Interne fout', 'INTERNAL_ERROR', [], 500);
        }
    }

    /**
     * DELETE /api/orders/{id}
     */
    public function destroy(): Response
    {
        try {
            $this->requirePermission('order', 'destroy');
            $id = (int)$this->getRequest()->getParam('id');

            $this->service->deleteOrder($id);

            return $this->success(['message' => 'Bestelling verwijderd']);
        } catch (ResourceNotFoundException $e) {
            return $this->notFound($e->getMessage());
        } catch (ValidationException $e) {
            return $this->error($e->getMessage(), 'VALIDATION_ERROR', [], 422);
        } catch (\GaragePro\Exceptions\AuthorizationException $e) {
            throw $e;
        } catch (\Exception $e) {
            return $this->error('Interne fout', 'INTERNAL_ERROR', [], 500);
        }
    }

    // ── Items ───────────────────────────────────────────────────────────

    /**
     * GET /api/orders/{id}/items
     */
    public function getItems(): Response
    {
        try {
            $this->requirePermission('order', 'show');
            $id = (int)$this->getRequest()->getParam('id');
            $items = $this->service->getOrderItems($id);

            return $this->success(['items' => $this->filterRowsForRole($items, self::SENSITIVE)]);
        } catch (\GaragePro\Exceptions\AuthorizationException $e) {
            throw $e;
        } catch (\Exception $e) {
            return $this->error('Interne fout', 'INTERNAL_ERROR', [], 500);
        }
    }

    /**
     * POST /api/orders/{id}/items
     */
    public function addItem(): Response
    {
        try {
            $this->requirePermission('order', 'store');
            $orderId = (int)$this->getRequest()->getParam('id');
            $data = $this->getRequest()->getJson();

            $itemId = $this->service->addOrderItem($orderId, $data);

            return $this->success(['id' => $itemId], 201);
        } catch (ValidationException $e) {
            return $this->error($e->getMessage(), 'VALIDATION_ERROR', [], 422);
        } catch (ResourceNotFoundException $e) {
            return $this->notFound($e->getMessage());
        } catch (\GaragePro\Exceptions\AuthorizationException $e) {
            throw $e;
        } catch (\Exception $e) {
            return $this->handleInternalError('Order addItem error', $e);
        }
    }

    /**
     * PUT /api/orders/{id}/items/{itemId}
     */
    public function updateItem(): Response
    {
        try {
            $this->requirePermission('order', 'update');
            $orderId = (int)$this->getRequest()->getParam('id');
            $itemId = (int)$this->getRequest()->getParam('itemId');
            $data = $this->getRequest()->getJson();

            $this->service->updateOrderItem($itemId, $data, $orderId);

            return $this->success(['message' => 'Item bijgewerkt']);
        } catch (ValidationException $e) {
            return $this->error($e->getMessage(), 'VALIDATION_ERROR', [], 422);
        } catch (ResourceNotFoundException $e) {
            return $this->notFound($e->getMessage());
        } catch (\GaragePro\Exceptions\AuthorizationException $e) {
            throw $e;
        } catch (\Exception $e) {
            return $this->handleInternalError('Order updateItem error', $e);
        }
    }

    /**
     * DELETE /api/orders/{id}/items/{itemId}
     */
    public function removeItem(): Response
    {
        try {
            $this->requirePermission('order', 'destroy');
            $orderId = (int)$this->getRequest()->getParam('id');
            $itemId = (int)$this->getRequest()->getParam('itemId');

            $this->service->removeOrderItem($itemId, $orderId);

            return $this->success(['message' => 'Item verwijderd']);
        } catch (ValidationException $e) {
            return $this->error($e->getMessage(), 'VALIDATION_ERROR', [], 422);
        } catch (ResourceNotFoundException $e) {
            return $this->notFound($e->getMessage());
        } catch (\GaragePro\Exceptions\AuthorizationException $e) {
            throw $e;
        } catch (\Exception $e) {
            return $this->error('Interne fout', 'INTERNAL_ERROR', [], 500);
        }
    }

    // ── Ontvangst ───────────────────────────────────────────────────────

    /**
     * POST /api/orders/{id}/receive
     * Body: { items: [{ item_id: 1, received_quantity: 5 }, ...] }
     */
    public function receiveItems(): Response
    {
        try {
            $this->requirePermission('order', 'update');
            $orderId = (int)$this->getRequest()->getParam('id');
            $data = $this->getRequest()->getJson();
            if ($unknownError = $this->unknownFieldsError($data, ['items', 'changed_by'])) {
                return $unknownError;
            }
            $changedBy = $data['changed_by'] ?? null;

            if (!isset($data['items']) || !is_array($data['items'])) {
                return $this->error('Items array is verplicht', 'VALIDATION_ERROR', [], 422);
            }

            $items = [];
            foreach ($data['items'] as $item) {
                if (!is_array($item)) {
                    return $this->error('items moet een array van objecten zijn', 'VALIDATION_ERROR', [], 422);
                }
                if (
                    $unknownError = $this->unknownFieldsError(
                        $item,
                        ['item_id', 'received_quantity', 'quantity']
                    )
                ) {
                    return $unknownError;
                }
                $qty = $item['received_quantity'] ?? $item['quantity'] ?? null;
                if (empty($item['item_id']) || $qty === null) {
                    return $this->error('item_id en received_quantity zijn verplicht per item', 'VALIDATION_ERROR', [], 422);
                }
                $items[] = ['item_id' => (int)$item['item_id'], 'quantity' => (int)$qty];
            }
            $result = $this->service->receiveItems($orderId, $items, $changedBy !== null ? (int)$changedBy : null);

            return $this->success(['message' => 'Items ontvangen'] + $result);
        } catch (ResourceNotFoundException $e) {
            return $this->notFound($e->getMessage());
        } catch (ValidationException $e) {
            return $this->error($e->getMessage(), 'VALIDATION_ERROR', [], 422);
        } catch (\GaragePro\Exceptions\AuthorizationException $e) {
            throw $e;
        } catch (\Exception $e) {
            return $this->handleInternalError('Order receiveItems error', $e);
        }
    }

    // ── Inkooporders aanmaken vanuit werkorder ──────────────────────────────

    /**
     * POST /api/v1/orders/from-workorder/{id}
     *
     * Maakt automatisch één inkooporder per leverancier aan
     * op basis van de niet-bestelde werkorder-regels (workorder_lines).
     * Vereist migration_v20 (workorder_lines tabel).
     */
    public function createFromWorkorder(): Response
    {
        try {
            $this->requirePermission('order', 'create');
            $workorderId = (int)$this->getRequest()->getParam('id');

            if ($workorderId <= 0) {
                return $this->error('Ongeldig werkorder-ID', 'VALIDATION_ERROR', [], 422);
            }

            $created = $this->service->createFromWorkOrder($workorderId);

            if (empty($created)) {
                return $this->success([
                    'message'        => 'Geen niet-bestelde regels gevonden voor dit werkorder',
                    'orders_created' => 0,
                    'orders'         => [],
                ], 200);
            }

            return $this->success([
                'message'        => count($created) . ' inkooporder(s) aangemaakt',
                'orders_created' => count($created),
                'orders'         => $created,
            ], 201);
        } catch (ResourceNotFoundException $e) {
            return $this->notFound($e->getMessage());
        } catch (ValidationException $e) {
            return $this->error($e->getMessage(), 'VALIDATION_ERROR', [], 422);
        } catch (\GaragePro\Exceptions\AuthorizationException $e) {
            throw $e;
        } catch (\Exception $e) {
            return $this->handleInternalError('Order createFromWorkorder error', $e);
        }
    }
}
