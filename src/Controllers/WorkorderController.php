<?php

declare(strict_types=1);

namespace GaragePro\Controllers;

use GaragePro\Core\Response;
use GaragePro\Exceptions\ResourceNotFoundException;
use GaragePro\Exceptions\ValidationException;
use GaragePro\Services\WorkorderService;
use GaragePro\Services\WorkorderStatusService;
use GaragePro\Validators\WorkorderValidator;

class WorkorderController extends ResourceController
{
    protected string $table = 'workorders';
    protected ?string $validatorClass = WorkorderValidator::class;
    protected string $entityName = 'Werkorder';
    protected string $resourceName = 'workorder';
    protected array $filterableColumns = ['status', 'priority', 'customer_id', 'vehicle_id', 'assigned_to'];
    protected array $searchColumns = ['id', 'workorder_number', 'customer_id', 'description', 'customer_name', 'vehicle_info'];
    protected array $allowedColumns = [
        'workorder_number', 'customer_id', 'customer_name', 'vehicle_id', 'vehicle_info',
        'description', 'status', 'priority', 'assigned_to', 'monteur_name',
        'estimated_hours', 'actual_hours', 'estimated_cost', 'actual_cost',
        'start_date', 'planned_date', 'estimated_completion_date', 'actual_completion_date',
        'completed_date', 'notes', 'km_in', 'km_out',
    ];

    /** Lazy-initialized — vermijdt DB-overhead bij endpoints die de service niet nodig hebben. */
    private ?WorkorderStatusService $statusService = null;
    private ?WorkorderService $workorderService = null;

    private function getStatusService(): WorkorderStatusService
    {
        return $this->statusService ??= new WorkorderStatusService();
    }

    private function getWorkorderService(): WorkorderService
    {
        return $this->workorderService ??= new WorkorderService($this->getRepo(), $this->getStatusService());
    }

    public function index(): Response
    {
        try {
            $this->requirePermission($this->getResourceName(), 'index');
            $pagination = $this->getPaginationParams();

            $filters = [];
            foreach ($this->filterableColumns as $col) {
                $val = $this->getRequest()->getQuery($col);
                if ($val !== null && $val !== '') {
                    $filters[$col] = $val;
                }
            }

            if ($search = $this->getRequest()->getQuery('search')) {
                $filters['search'] = $search;
            }

            $all = $this->getRequest()->getQuery('all') === '1';
            $data = $this->getWorkorderService()->listWithRelations(
                $pagination['page'],
                $pagination['per_page'],
                $filters,
                $all
            );

            return $this->success($data);
        } catch (\GaragePro\Exceptions\AuthenticationException $e) {
            return $this->error($e->getMessage(), 'AUTH_ERROR', [], 401);
        } catch (\GaragePro\Exceptions\AuthorizationException $e) {
            throw $e;
        } catch (\Exception $e) {
            $this->logger->error("{$this->entityName} index error", ['error' => $e->getMessage()]);
            return $this->error('Interne fout', 'INTERNAL_ERROR', [], 500);
        }
    }

    public function show(): Response
    {
        try {
            $this->requirePermission($this->getResourceName(), 'show');
            $id = (int) $this->getRequest()->getParam('id');

            $item = $this->getWorkorderService()->findByIdWithRelations($id);
            if (!$item) {
                return $this->notFound("{$this->entityName} niet gevonden");
            }

            return $this->success($item);
        } catch (\GaragePro\Exceptions\AuthenticationException $e) {
            return $this->error($e->getMessage(), 'AUTH_ERROR', [], 401);
        } catch (\GaragePro\Exceptions\AuthorizationException $e) {
            throw $e;
        } catch (\Exception $e) {
            return $this->error('Interne fout', 'INTERNAL_ERROR', [], 500);
        }
    }

    // -------------------------------------------------------------------------
    // POST /api/v1/workorders
    // -------------------------------------------------------------------------

    /**
     * Werkorder aanmaken met validatie.
     */
    public function store(): Response
    {
        try {
            $this->requirePermission('workorder', 'store');
            $data = $this->getRequest()->getJson();
            if ($unknownError = $this->rejectUnknownFields($data)) {
                return $unknownError;
            }

            $id = $this->getWorkorderService()->create($data);
            $row = $this->getWorkorderService()->findByIdWithRelations((int) $id);
            return $this->success($row ?? ['id' => $id], 201);
        } catch (\GaragePro\Exceptions\AuthenticationException $e) {
            return $this->error($e->getMessage(), 'AUTH_ERROR', [], 401);
        } catch (\GaragePro\Exceptions\AuthorizationException $e) {
            throw $e;
        } catch (ValidationException $e) {
            return $this->error($e->getMessage(), 'VALIDATION_ERROR', [], 422);
        } catch (\Exception $e) {
            return $this->handleInternalError('Werkorder store error', $e);
        }
    }

    // -------------------------------------------------------------------------
    // PUT /api/v1/workorders/{id}
    // -------------------------------------------------------------------------

    /**
     * Werkorder bijwerken — delegeert statuswissels naar WorkorderStatusService.
     */
    public function update(): Response
    {
        try {
            $user = $this->requirePermission('workorder', 'update');
            $id   = (int) $this->getRequest()->getParam('id');
            $data = $this->getRequest()->getJson();
            if ($unknownError = $this->rejectUnknownFields($data, ['status_change_reason'])) {
                return $unknownError;
            }

            $result = $this->getWorkorderService()->update($id, $data, $user);

            return $this->success($result);
        } catch (\GaragePro\Exceptions\AuthenticationException $e) {
            return $this->error($e->getMessage(), 'AUTH_ERROR', [], 401);
        } catch (\GaragePro\Exceptions\AuthorizationException $e) {
            throw $e;
        } catch (ValidationException $e) {
            return $this->error($e->getMessage(), 'VALIDATION_ERROR', [], 422);
        } catch (ResourceNotFoundException $e) {
            return $this->notFound($e->getMessage());
        } catch (\InvalidArgumentException $e) {
            return $this->error($e->getMessage(), 'INVALID_TRANSITION', [], 422);
        } catch (\RuntimeException $e) {
            return $this->error($e->getMessage(), 'NOT_FOUND', [], 404);
        } catch (\Exception $e) {
            return $this->handleInternalError("{$this->entityName} update error", $e);
        }
    }

    /**
     * DELETE-guard: alleen een nog niet gestart (OPEN) of geannuleerd
     * werkorder zonder facturen mag weg. INVOICED/COMPLETED/actief werk
     * verwijderen vernietigt facturatie- en historiecontext.
     */
    protected function beforeDestroy(array $existing): ?Response
    {
        $status = (string) ($existing['status'] ?? '');
        if (!in_array($status, ['OPEN', 'CANCELLED'], true)) {
            return $this->error(
                "Werkorder met status {$status} kan niet verwijderd worden; annuleer het eerst",
                'VALIDATION_ERROR',
                [],
                422
            );
        }
        $invoices = \GaragePro\Core\Database::fetchOne(
            'SELECT COUNT(*) AS c FROM invoices WHERE workorder_id = ?',
            [(int) $existing['id']]
        );
        if ((int) ($invoices['c'] ?? 0) > 0) {
            return $this->error(
                'Werkorder met facturen kan niet verwijderd worden',
                'VALIDATION_ERROR',
                [],
                422
            );
        }
        return null;
    }

    // -------------------------------------------------------------------------
    // POST /api/v1/workorders/{id}/change-status
    // -------------------------------------------------------------------------

    /**
     * Dedicated endpoint voor statuswissels (knoppen/UI).
     * Delegeert volledig naar WorkorderStatusService::change().
     */
    public function changeStatus(): Response
    {
        try {
            $user = $this->requirePermission('workorder', 'update');
            $id   = (int) $this->getRequest()->getParam('id');
            $data = $this->getRequest()->getJson();
            if ($unknownError = $this->unknownFieldsError($data, ['status', 'reason'])) {
                return $unknownError;
            }

            if (!is_string($data['status'] ?? null) || trim($data['status']) === '') {
                return $this->error('Status is verplicht', 'VALIDATION_ERROR', [], 422);
            }
            if (isset($data['reason']) && !is_string($data['reason'])) {
                return $this->error('reason moet tekst zijn', 'VALIDATION_ERROR', [], 422);
            }

            $newStatus = $data['status'];
            $reason    = $data['reason'] ?? null;

            $result = $this->getStatusService()->change($id, $newStatus, $user, $reason);

            return $this->success([
                'id'           => $id,
                'old_status'   => $result['old_status'],
                'new_status'   => $result['new_status'],
                'message'      => "Status gewijzigd naar {$result['new_status']}",
                'notification' => $result['notification'],
            ]);
        } catch (\InvalidArgumentException $e) {
            // Ongeldige transitie — geef terugkoppeling aan de UI
            return $this->error($e->getMessage(), 'INVALID_TRANSITION', [], 422);
        } catch (\RuntimeException $e) {
            // Werkorder niet gevonden
            return $this->error($e->getMessage(), 'NOT_FOUND', [], 404);
        } catch (\GaragePro\Exceptions\AuthenticationException $e) {
            return $this->error($e->getMessage(), 'AUTH_ERROR', [], 401);
        } catch (\Exception $e) {
            return $this->handleInternalError('Status change error', $e);
        }
    }

    // -------------------------------------------------------------------------
    // GET /api/v1/workorders/{id}/available-statuses
    // -------------------------------------------------------------------------

    /**
     * Geeft beschikbare transities voor de huidige status — via WorkorderStatusService.
     */
    public function getAvailableStatuses(): Response
    {
        try {
            $this->requirePermission('workorder', 'show');
            $id = (int) $this->getRequest()->getParam('id');

            $result = $this->getStatusService()->getAvailableTransitions($id);

            return $this->success($result);
        } catch (\RuntimeException $e) {
            return $this->notFound($e->getMessage());
        } catch (\GaragePro\Exceptions\AuthenticationException $e) {
            return $this->error($e->getMessage(), 'AUTH_ERROR', [], 401);
        } catch (\Exception $e) {
            return $this->handleInternalError('Get available statuses error', $e);
        }
    }

    // -------------------------------------------------------------------------
    // GET /api/v1/workorders/{id}/status-history
    // -------------------------------------------------------------------------

    /**
     * Geeft volledige statushistorie — via WorkorderStatusService.
     */
    public function getStatusHistory(): Response
    {
        try {
            $this->requirePermission('workorder', 'show');
            $id = (int) $this->getRequest()->getParam('id');

            $result = $this->getStatusService()->getHistory($id);

            return $this->success($result);
        } catch (\GaragePro\Exceptions\AuthenticationException $e) {
            return $this->error($e->getMessage(), 'AUTH_ERROR', [], 401);
        } catch (\Exception $e) {
            return $this->handleInternalError('Get status history error', $e);
        }
    }
}
