<?php

declare(strict_types=1);

namespace GaragePro\Controllers;

use GaragePro\Core\Controller;
use GaragePro\Core\Database;
use GaragePro\Core\Response;
use GaragePro\Services\WorkorderStatusService;

/**
 * WorkorderRevisionController
 *
 * Beheert herzieningsverzoeken voor werkbonnen (migratie v17, bidirectionele workflow).
 *
 * Routes (public/index.php):
 *   GET    /api/v1/workorder-revisions                      -> index
 *   POST   /api/v1/workorder-revisions                      -> store
 *   GET    /api/v1/workorder-revisions/by-workorder/{id}    -> getByWorkorder
 *   GET    /api/v1/workorder-revisions/{id}                 -> show
 *   PUT    /api/v1/workorder-revisions/{id}                 -> update
 *   DELETE /api/v1/workorder-revisions/{id}                 -> destroy
 *   POST   /api/v1/workorder-revisions/{id}/approve         -> approve
 *   POST   /api/v1/workorder-revisions/{id}/reject          -> reject
 */
class WorkorderRevisionController extends Controller
{
    private const TABLE = 'workorder_revisions';
    private const VALID_REASONS = [
        'extra_damage_found',
        'parts_unavailable',
        'additional_work_needed',
        'customer_request',
        'estimate_adjustment',
    ];
    private const WAITING_STATUS = 'WAITING_APPROVAL';

    private function db(): \PDO
    {
        return Database::getInstance();
    }

    /**
     * Status waar een werkorder na approve/reject naar teruggaat.
     * Server-side bepaald uit de opgeslagen from_status; client-input
     * (to_status) wordt nooit vertrouwd. Onbekend/terminaal -> IN_PROGRESS.
     */
    public static function restoreStatus(?string $fromStatus): string
    {
        return in_array($fromStatus, ['OPEN', 'IN_PROGRESS', 'WAITING_PARTS'], true)
            ? $fromStatus
            : 'IN_PROGRESS';
    }

    private function workorderStatus(int $workorderId): ?string
    {
        $stmt = $this->db()->prepare('SELECT status FROM workorders WHERE id = ?');
        $stmt->execute([$workorderId]);
        $status = $stmt->fetchColumn();
        return $status === false ? null : (string) $status;
    }

    /** GET /api/v1/workorder-revisions */
    public function index(): Response
    {
        try {
            $this->requirePermission('workorder', 'index');
            $where  = [];
            $params = [];
            $filterStatus = $this->getRequest()->getQuery('status');
            if ($filterStatus !== null && $filterStatus !== '') {
                $where[] = 'r.status = ?';
                $params[] = $filterStatus;
            }
            $filterWorkorder = $this->getRequest()->getQuery('workorder_id');
            if ($filterWorkorder !== null && $filterWorkorder !== '') {
                $where[] = 'r.workorder_id = ?';
                $params[] = (int)$filterWorkorder;
            }
            $whereClause = $where ? 'WHERE ' . implode(' AND ', $where) : '';
            $stmt = $this->db()->prepare(
                "SELECT r.*, w.workorder_number, w.customer_name, w.vehicle_info, v.license_plate
                   FROM " . self::TABLE . " r
              LEFT JOIN workorders w ON w.id = r.workorder_id
              LEFT JOIN vehicles v ON v.id = w.vehicle_id
                {$whereClause}
               ORDER BY r.created_at DESC"
            );
            $stmt->execute($params);
            return $this->success($stmt->fetchAll(\PDO::FETCH_ASSOC));
        } catch (\GaragePro\Exceptions\AuthenticationException $e) {
            return $this->error($e->getMessage(), 'AUTH_ERROR', [], 401);
        } catch (\GaragePro\Exceptions\AuthorizationException $e) {
            throw $e;
        } catch (\Exception $e) {
            return $this->handleInternalError('WorkorderRevision index error', $e);
        }
    }

    /** POST /api/v1/workorder-revisions */
    public function store(): Response
    {
        try {
            $user = $this->requirePermission('workorder', 'update');
            $data = $this->getRequest()->getJson();
            if (
                $unknownError = $this->unknownFieldsError($data, [
                    'workorder_id', 'reason', 'description', 'internal_notes',
                    'additional_cost_estimate', 'additional_hours_estimate',
                ])
            ) {
                return $unknownError;
            }

            foreach (['workorder_id', 'reason', 'description'] as $field) {
                if (empty($data[$field])) {
                    return $this->error("Veld '{$field}' is verplicht.", 'VALIDATION_ERROR', [], 422);
                }
            }
            if (!in_array($data['reason'], self::VALID_REASONS, true)) {
                return $this->error(
                    'Ongeldige reden. Kies uit: ' . implode(', ', self::VALID_REASONS),
                    'VALIDATION_ERROR',
                    [],
                    422
                );
            }

            $workorderId = (int)$data['workorder_id'];
            $db = $this->db();

            $stmt = $db->prepare('SELECT id, status FROM workorders WHERE id = ?');
            $stmt->execute([$workorderId]);
            $workorder = $stmt->fetch(\PDO::FETCH_ASSOC);
            if (!$workorder) {
                return $this->notFound("Werkbon #{$workorderId} niet gevonden");
            }

            // Statussen zijn server-side: from = actuele WO-status,
            // to = WAITING_APPROVAL. Client-waarden worden genegeerd.
            $fromStatus = (string) $workorder['status'];
            $toStatus   = self::WAITING_STATUS;
            if ($fromStatus === self::WAITING_STATUS) {
                return $this->error(
                    'Werkorder wacht al op goedkeuring',
                    'INVALID_STATE',
                    [],
                    409
                );
            }

            $db->beginTransaction();
            try {
                $stmtMax = $db->prepare(
                    'SELECT COALESCE(MAX(revision_number), 0) FROM ' . self::TABLE . ' WHERE workorder_id = ?'
                );
                $stmtMax->execute([$workorderId]);
                $nextNumber = (int)$stmtMax->fetchColumn() + 1;

                $stmtInsert = $db->prepare(
                    'INSERT INTO ' . self::TABLE .
                    ' (workorder_id, revision_number, reason, description,
                         internal_notes, additional_cost_estimate, additional_hours_estimate,
                         from_status, to_status, created_by, created_by_name, status)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, \'pending\')'
                );
                $stmtInsert->execute([
                    $workorderId,
                    $nextNumber,
                    $data['reason'],
                    $data['description'],
                    $data['internal_notes']            ?? null,
                    $data['additional_cost_estimate']  ?? null,
                    $data['additional_hours_estimate'] ?? null,
                    $fromStatus,
                    $toStatus,
                    $user['user_id'] ?? null,
                    $user['name']    ?? null,
                ]);
                $revisionId = (int)$db->lastInsertId();

                // Via statusservice: transitie-validatie + history + timer.
                // Terminale statussen (INVOICED/CANCELLED/COMPLETED) falen hier.
                (new WorkorderStatusService())->change(
                    $workorderId,
                    self::WAITING_STATUS,
                    $user,
                    'Herzieningsverzoek #' . $revisionId
                );
                $db->commit();
            } catch (\InvalidArgumentException $e) {
                $db->rollBack();
                return $this->error($e->getMessage(), 'INVALID_TRANSITION', [], 422);
            } catch (\Throwable $e) {
                if ($db->inTransaction()) {
                    $db->rollBack();
                }
                throw $e;
            }

            $this->logger->info('WorkorderRevision aangemaakt', [
                'revision_id'  => $revisionId,
                'workorder_id' => $workorderId,
                'user_id'      => $user['user_id'] ?? null,
            ]);

            return $this->success(['id' => $revisionId, 'revision_number' => $nextNumber], 201);
        } catch (\GaragePro\Exceptions\AuthenticationException $e) {
            return $this->error($e->getMessage(), 'AUTH_ERROR', [], 401);
        } catch (\GaragePro\Exceptions\AuthorizationException $e) {
            throw $e;
        } catch (\Exception $e) {
            return $this->handleInternalError('WorkorderRevision store error', $e);
        }
    }

    /** GET /api/v1/workorder-revisions/{id} */
    public function show(int $id): Response
    {
        try {
            $this->requirePermission('workorder', 'index');
            $stmt = $this->db()->prepare(
                'SELECT r.*, w.workorder_number, w.customer_name, w.vehicle_info, v.license_plate, w.status AS workorder_status
                   FROM ' . self::TABLE . ' r
              LEFT JOIN workorders w ON w.id = r.workorder_id
              LEFT JOIN vehicles v ON v.id = w.vehicle_id
                  WHERE r.id = ?'
            );
            $stmt->execute([$id]);
            $row = $stmt->fetch(\PDO::FETCH_ASSOC);
            if (!$row) {
                return $this->notFound("Herzieningsverzoek #{$id} niet gevonden");
            }
            return $this->success($row);
        } catch (\GaragePro\Exceptions\AuthenticationException $e) {
            return $this->error($e->getMessage(), 'AUTH_ERROR', [], 401);
        } catch (\GaragePro\Exceptions\AuthorizationException $e) {
            throw $e;
        } catch (\Exception $e) {
            return $this->handleInternalError('WorkorderRevision show error', $e);
        }
    }

    /** PUT /api/v1/workorder-revisions/{id} */
    public function update(int $id): Response
    {
        try {
            $this->requirePermission('workorder', 'update');
            $data = $this->getRequest()->getJson();
            if (
                $unknownError = $this->unknownFieldsError($data, [
                    'reason', 'description', 'internal_notes',
                    'additional_cost_estimate', 'additional_hours_estimate',
                ])
            ) {
                return $unknownError;
            }

            $stmt = $this->db()->prepare('SELECT id, status FROM ' . self::TABLE . ' WHERE id = ?');
            $stmt->execute([$id]);
            $revision = $stmt->fetch(\PDO::FETCH_ASSOC);
            if (!$revision) {
                return $this->notFound("Herzieningsverzoek #{$id} niet gevonden");
            }
            if ($revision['status'] !== 'pending') {
                return $this->error(
                    "Kan niet wijzigen: status is '{$revision['status']}'.",
                    'INVALID_STATE',
                    [],
                    409
                );
            }

            // from/to_status zijn server-side en niet client-zetbaar
            $allowed = ['reason', 'description', 'internal_notes',
                        'additional_cost_estimate', 'additional_hours_estimate'];
            $sets = $values = [];
            foreach ($allowed as $col) {
                if (array_key_exists($col, $data)) {
                    if ($col === 'reason' && !in_array($data[$col], self::VALID_REASONS, true)) {
                        return $this->error(
                            'Ongeldige reden. Kies uit: ' . implode(', ', self::VALID_REASONS),
                            'VALIDATION_ERROR',
                            [],
                            422
                        );
                    }
                    $sets[]   = "{$col} = ?";
                    $values[] = $data[$col];
                }
            }
            if (empty($sets)) {
                return $this->error('Geen geldige velden opgegeven.', 'VALIDATION_ERROR', [], 422);
            }
            $values[] = $id;
            $this->db()->prepare(
                'UPDATE ' . self::TABLE . ' SET ' . implode(', ', $sets) . ' WHERE id = ?'
            )->execute($values);

            return $this->success(['updated' => true]);
        } catch (\GaragePro\Exceptions\AuthenticationException $e) {
            return $this->error($e->getMessage(), 'AUTH_ERROR', [], 401);
        } catch (\GaragePro\Exceptions\AuthorizationException $e) {
            throw $e;
        } catch (\Exception $e) {
            return $this->handleInternalError('WorkorderRevision update error', $e);
        }
    }

    /** DELETE /api/v1/workorder-revisions/{id} */
    public function destroy(int $id): Response
    {
        try {
            $db = $this->db();

            $stmt = $db->prepare('SELECT id, status, workorder_id, from_status FROM ' . self::TABLE . ' WHERE id = ?');
            $stmt->execute([$id]);
            $revision = $stmt->fetch(\PDO::FETCH_ASSOC);
            if (!$revision) {
                return $this->notFound("Herzieningsverzoek #{$id} niet gevonden");
            }
            if ($revision['status'] !== 'pending') {
                return $this->error(
                    "Kan niet verwijderen: status is '{$revision['status']}'.",
                    'INVALID_STATE',
                    [],
                    409
                );
            }

            $user = $this->requirePermission('workorder', 'destroy');
            $workorderId = (int) $revision['workorder_id'];

            $db->beginTransaction();
            try {
                $db->prepare('DELETE FROM ' . self::TABLE . ' WHERE id = ?')->execute([$id]);

                $stmtCount = $db->prepare(
                    "SELECT COUNT(*) FROM " . self::TABLE . " WHERE workorder_id = ? AND status = 'pending'"
                );
                $stmtCount->execute([$workorderId]);
                if (
                    (int)$stmtCount->fetchColumn() === 0
                    && $this->workorderStatus($workorderId) === self::WAITING_STATUS
                ) {
                    (new WorkorderStatusService())->change(
                        $workorderId,
                        self::restoreStatus($revision['from_status'] ?? null),
                        $user,
                        'Herzieningsverzoek verwijderd'
                    );
                }
                $db->commit();
            } catch (\Throwable $e) {
                if ($db->inTransaction()) {
                    $db->rollBack();
                }
                throw $e;
            }

            return $this->success(['deleted' => true]);
        } catch (\GaragePro\Exceptions\AuthenticationException $e) {
            return $this->error($e->getMessage(), 'AUTH_ERROR', [], 401);
        } catch (\GaragePro\Exceptions\AuthorizationException $e) {
            throw $e;
        } catch (\Exception $e) {
            return $this->handleInternalError('WorkorderRevision destroy error', $e);
        }
    }

    /** POST /api/v1/workorder-revisions/{id}/approve */
    public function approve(int $id): Response
    {
        try {
            $user = $this->requirePermission('workorder', 'update');
            $data = $this->getRequest()->getJson();
            $db   = $this->db();

            $stmt = $db->prepare('SELECT id, status, workorder_id, from_status FROM ' . self::TABLE . ' WHERE id = ?');
            $stmt->execute([$id]);
            $revision = $stmt->fetch(\PDO::FETCH_ASSOC);
            if (!$revision) {
                return $this->notFound("Herzieningsverzoek #{$id} niet gevonden");
            }
            if ($revision['status'] !== 'pending') {
                return $this->error(
                    "Kan niet goedkeuren: status is '{$revision['status']}'.",
                    'INVALID_STATE',
                    [],
                    409
                );
            }

            $approvedByCustomerId = $data['approved_by_customer_id'] ?? null;
            $workorderId = (int) $revision['workorder_id'];
            if ($this->workorderStatus($workorderId) !== self::WAITING_STATUS) {
                return $this->error(
                    'Werkorder wacht niet (meer) op goedkeuring',
                    'INVALID_STATE',
                    [],
                    409
                );
            }
            // Doelstatus server-side: terug naar oorspronkelijke status,
            // nooit client-to_status (bv. INVOICED).
            $newStatus = self::restoreStatus($revision['from_status'] ?? null);

            $db->beginTransaction();
            try {
                $db->prepare(
                    "UPDATE " . self::TABLE . " SET status = 'approved', approval_date = NOW(), approved_by_customer_id = ? WHERE id = ? AND status = 'pending'"
                )->execute([$approvedByCustomerId, $id]);
                (new WorkorderStatusService())->change(
                    $workorderId,
                    $newStatus,
                    $user,
                    'Herzieningsverzoek #' . $id . ' goedgekeurd'
                );
                $db->commit();
            } catch (\InvalidArgumentException $e) {
                $db->rollBack();
                return $this->error($e->getMessage(), 'INVALID_TRANSITION', [], 422);
            } catch (\Throwable $e) {
                if ($db->inTransaction()) {
                    $db->rollBack();
                }
                throw $e;
            }

            $this->logger->info('WorkorderRevision goedgekeurd', [
                'revision_id'  => $id,
                'workorder_id' => $workorderId,
                'new_status'   => $newStatus,
                'approved_by'  => $user['user_id'] ?? null,
            ]);

            return $this->success([
                'approved'     => true,
                'workorder_id' => $workorderId,
                'new_status'   => $newStatus,
            ]);
        } catch (\GaragePro\Exceptions\AuthenticationException $e) {
            return $this->error($e->getMessage(), 'AUTH_ERROR', [], 401);
        } catch (\GaragePro\Exceptions\AuthorizationException $e) {
            throw $e;
        } catch (\Exception $e) {
            return $this->handleInternalError('WorkorderRevision approve error', $e);
        }
    }

    /** POST /api/v1/workorder-revisions/{id}/reject */
    public function reject(int $id): Response
    {
        try {
            $user = $this->requirePermission('workorder', 'update');
            $data = $this->getRequest()->getJson();
            $db   = $this->db();

            $stmt = $db->prepare('SELECT id, status, workorder_id, from_status FROM ' . self::TABLE . ' WHERE id = ?');
            $stmt->execute([$id]);
            $revision = $stmt->fetch(\PDO::FETCH_ASSOC);
            if (!$revision) {
                return $this->notFound("Herzieningsverzoek #{$id} niet gevonden");
            }
            if ($revision['status'] !== 'pending') {
                return $this->error(
                    "Kan niet afwijzen: status is '{$revision['status']}'.",
                    'INVALID_STATE',
                    [],
                    409
                );
            }

            $rejectionReason = $data['rejection_reason'] ?? null;
            $workorderId = (int) $revision['workorder_id'];
            $previousStatus = self::restoreStatus($revision['from_status'] ?? null);

            $db->beginTransaction();
            try {
                $db->prepare(
                    "UPDATE " . self::TABLE . " SET status = 'rejected', rejection_reason = ? WHERE id = ? AND status = 'pending'"
                )->execute([$rejectionReason, $id]);
                if ($this->workorderStatus($workorderId) === self::WAITING_STATUS) {
                    (new WorkorderStatusService())->change(
                        $workorderId,
                        $previousStatus,
                        $user,
                        'Herzieningsverzoek #' . $id . ' afgewezen'
                    );
                }
                $db->commit();
            } catch (\InvalidArgumentException $e) {
                $db->rollBack();
                return $this->error($e->getMessage(), 'INVALID_TRANSITION', [], 422);
            } catch (\Throwable $e) {
                if ($db->inTransaction()) {
                    $db->rollBack();
                }
                throw $e;
            }

            $this->logger->info('WorkorderRevision afgewezen', [
                'revision_id'     => $id,
                'workorder_id'    => $workorderId,
                'restored_status' => $previousStatus,
                'rejected_by'     => $user['user_id'] ?? null,
            ]);

            return $this->success([
                'rejected'        => true,
                'workorder_id'    => $workorderId,
                'restored_status' => $previousStatus,
            ]);
        } catch (\GaragePro\Exceptions\AuthenticationException $e) {
            return $this->error($e->getMessage(), 'AUTH_ERROR', [], 401);
        } catch (\GaragePro\Exceptions\AuthorizationException $e) {
            throw $e;
        } catch (\Exception $e) {
            return $this->handleInternalError('WorkorderRevision reject error', $e);
        }
    }

    /** GET /api/v1/workorder-revisions/by-workorder/{workorder_id} */
    public function getByWorkorder(int $workorderId): Response
    {
        try {
            $this->requirePermission('workorder', 'index');
            $db = $this->db();

            $stmtW = $db->prepare('SELECT id, workorder_number FROM workorders WHERE id = ?');
            $stmtW->execute([$workorderId]);
            $workorder = $stmtW->fetch(\PDO::FETCH_ASSOC);
            if (!$workorder) {
                return $this->notFound("Werkbon #{$workorderId} niet gevonden");
            }

            $stmt = $db->prepare(
                'SELECT r.* FROM ' . self::TABLE . ' r WHERE r.workorder_id = ? ORDER BY r.created_at DESC'
            );
            $stmt->execute([$workorderId]);
            $revisions = $stmt->fetchAll(\PDO::FETCH_ASSOC);

            return $this->success([
                'workorder_id'     => $workorderId,
                'workorder_number' => $workorder['workorder_number'],
                'revisions'        => $revisions,
                'total'            => count($revisions),
                'pending_count'    => count(array_filter($revisions, fn($r) => $r['status'] === 'pending')),
            ]);
        } catch (\GaragePro\Exceptions\AuthenticationException $e) {
            return $this->error($e->getMessage(), 'AUTH_ERROR', [], 401);
        } catch (\GaragePro\Exceptions\AuthorizationException $e) {
            throw $e;
        } catch (\Exception $e) {
            return $this->handleInternalError('WorkorderRevision getByWorkorder error', $e);
        }
    }
}
