<?php

declare(strict_types=1);

namespace GaragePro\Controllers;

use GaragePro\Core\Controller;
use GaragePro\Core\Database;
use GaragePro\Core\GenericRepository;
use GaragePro\Core\Response;

/**
 * GarageRegisterController — Wettelijk verplicht immutable register
 *
 * - Records kunnen NIET verwijderd worden
 * - Wijzigingen worden gelogd in garage_register_audit
 * - Vergrendelde records (is_locked=1) kunnen niet meer gewijzigd worden
 */
class GarageRegisterController extends Controller
{
    private GenericRepository $repo;

    private array $allowedColumns = [
        'sequence_number', 'date_in', 'date_out', 'license_plate',
        'chassis_number', 'vat_number_contractor', 'code',
        'invoice_number', 'description', 'is_locked',
    ];

    public function __construct(?\GaragePro\Core\Request $request = null)
    {
        parent::__construct($request);
        $this->repo = new GenericRepository('garage_register', $this->allowedColumns, [
            'license_plate', 'chassis_number', 'invoice_number', 'description',
        ]);
    }

    /**
     * GET /api/v1/garage-register — lijst met paginatie
     */
    public function index(): Response
    {
        try {
            $this->requirePermission('garage_register', 'index');
            $pagination = $this->getPaginationParams();

            $filters = [];
            if ($code = $this->getRequest()->getQuery('code')) {
                $filters['code'] = $code;
            }
            if ($search = $this->getRequest()->getQuery('search')) {
                $filters['search'] = $search;
            }

            if ($this->getRequest()->getQuery('all') === '1') {
                $items = $this->repo->findAll();
                return $this->success(['items' => $items, 'total' => count($items)]);
            }

            $data = $this->repo->paginateFiltered($pagination['page'], $pagination['per_page'], $filters);
            return $this->success($data);
        } catch (\GaragePro\Exceptions\AuthorizationException $e) {
            throw $e;
        } catch (\Exception $e) {
            $this->logger->error('GarageRegister index error', ['error' => $e->getMessage()]);
            return $this->error('Interne fout', 'INTERNAL_ERROR', [], 500);
        }
    }

    /**
     * GET /api/v1/garage-register/{id}
     */
    public function show(): Response
    {
        try {
            $this->requirePermission('garage_register', 'show');
            $id = (int)$this->getRequest()->getParam('id');
            $item = $this->repo->findById($id);

            if (!$item) {
                return $this->notFound('Garageregister entry niet gevonden');
            }

            return $this->success($item);
        } catch (\GaragePro\Exceptions\AuthorizationException $e) {
            throw $e;
        } catch (\Exception $e) {
            return $this->error('Interne fout', 'INTERNAL_ERROR', [], 500);
        }
    }

    /**
     * POST /api/v1/garage-register — nieuw record + audit trail
     */
    public function store(): Response
    {
        try {
            $user = $this->requirePermission('garage_register', 'store');
            $data = $this->getRequest()->getJson();
            if ($unknownError = $this->unknownFieldsError($data, $this->allowedColumns)) {
                return $unknownError;
            }

            // Auto-assign next sequence number if not provided
            if (empty($data['sequence_number'])) {
                $max = Database::fetchOne("SELECT MAX(sequence_number) as max_seq FROM garage_register");
                $data['sequence_number'] = ($max['max_seq'] ?? 0) + 1;
            }

            Database::beginTransaction();

            $id = $this->repo->create($data);

            // Audit trail
            $this->audit($id, 'created', $user['name'] ?? $user['email'] ?? 'system', null, $data);

            Database::commit();

            return $this->success(['id' => $id, 'sequence_number' => $data['sequence_number']], 201);
        } catch (\GaragePro\Exceptions\AuthorizationException $e) {
            throw $e;
        } catch (\Exception $e) {
            Database::rollback();
            return $this->handleInternalError('GarageRegister store error', $e);
        }
    }

    /**
     * PUT /api/v1/garage-register/{id} — update met audit trail (niet als locked)
     */
    public function update(): Response
    {
        try {
            $user = $this->requirePermission('garage_register', 'update');
            $id = (int)$this->getRequest()->getParam('id');
            $data = $this->getRequest()->getJson();
            if ($unknownError = $this->unknownFieldsError($data, $this->allowedColumns)) {
                return $unknownError;
            }

            $existing = $this->repo->findById($id);
            if (!$existing) {
                return $this->notFound('Garageregister entry niet gevonden');
            }

            if ($existing['is_locked']) {
                return $this->error('Dit record is vergrendeld en kan niet meer gewijzigd worden', 'LOCKED', [], 403);
            }

            Database::beginTransaction();

            $this->repo->updateRecord($id, $data);

            // Audit trail
            $this->audit($id, 'updated', $user['name'] ?? $user['email'] ?? 'system', $existing, $data);

            Database::commit();

            return $this->success(['id' => $id, 'message' => 'Garageregister bijgewerkt']);
        } catch (\GaragePro\Exceptions\AuthorizationException $e) {
            throw $e;
        } catch (\Exception $e) {
            Database::rollback();
            return $this->handleInternalError('GarageRegister update error', $e);
        }
    }

    /**
     * PATCH /api/v1/garage-register/{id}/lock — vergrendel record (onherroepelijk)
     */
    public function lock(): Response
    {
        try {
            $user = $this->requirePermission('garage_register', 'update');
            $id = (int)$this->getRequest()->getParam('id');

            $existing = $this->repo->findById($id);
            if (!$existing) {
                return $this->notFound('Garageregister entry niet gevonden');
            }

            Database::beginTransaction();

            $this->repo->updateRecord($id, ['is_locked' => 1]);
            $this->audit($id, 'locked', $user['name'] ?? $user['email'] ?? 'system', $existing, ['is_locked' => 1]);

            Database::commit();

            return $this->success(['id' => $id, 'message' => 'Record vergrendeld']);
        } catch (\GaragePro\Exceptions\AuthorizationException $e) {
            throw $e;
        } catch (\Exception $e) {
            Database::rollback();
            return $this->error('Interne fout', 'INTERNAL_ERROR', [], 500);
        }
    }

    /**
     * GET /api/v1/garage-register/{id}/audit — audit trail ophalen
     */
    public function getAudit(): Response
    {
        try {
            $this->requirePermission('garage_register', 'show');
            $id = (int)$this->getRequest()->getParam('id');

            $trail = Database::fetchAll(
                "SELECT * FROM garage_register_audit WHERE register_id = ? ORDER BY created_at DESC",
                [$id]
            );

            return $this->success($trail);
        } catch (\GaragePro\Exceptions\AuthorizationException $e) {
            throw $e;
        } catch (\Exception $e) {
            return $this->error('Interne fout', 'INTERNAL_ERROR', [], 500);
        }
    }

    /**
     * DELETE is NOT allowed — garageregister is wettelijk verplicht immutable.
     */
    public function destroy(): Response
    {
        return $this->error(
            'Garageregister records mogen niet verwijderd worden (wettelijke verplichting)',
            'NOT_ALLOWED',
            [],
            403
        );
    }

    /**
     * Write audit trail entry.
     */
    private function audit(int $registerId, string $action, string $changedBy, ?array $oldValues, ?array $newValues): void
    {
        Database::execute(
            "INSERT INTO garage_register_audit (register_id, action, changed_by, old_values, new_values, ip_address)
             VALUES (?, ?, ?, ?, ?, ?)",
            [
                $registerId,
                $action,
                $changedBy,
                $oldValues ? json_encode($oldValues) : null,
                $newValues ? json_encode($newValues) : null,
                $_SERVER['REMOTE_ADDR'] ?? null,
            ]
        );
    }
}
