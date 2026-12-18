<?php

declare(strict_types=1);

namespace GaragePro\Controllers;

use GaragePro\Core\Controller;
use GaragePro\Core\Database;
use GaragePro\Core\Response;
use GaragePro\Services\StatusCache;

/**
 * StatusController
 *
 * Beheert de workflow-statussen vastgelegd in de `status_definitions` tabel.
 * Alle GET-routes lezen via StatusCache (APCu, TTL 5 min).
 *
 * Routes (public/index.php):
 *   GET  /api/v1/statuses                            -> index
 *   GET  /api/v1/statuses/pipeline                   -> getPipeline
 *   GET  /api/v1/statuses/transitions/{from_status}  -> getTransitions
 *   GET  /api/v1/statuses/buttons/{workorder_id}     -> getStatusButtons
 *   GET  /api/v1/statuses/{status_code}              -> show
 *   POST /api/v1/statuses/cache/clear                -> clearCache  (admin)
 */
class StatusController extends Controller
{
    private StatusCache $cache;

    public function __construct()
    {
        parent::__construct();
        $this->cache = new StatusCache();
    }

    private function db(): \PDO
    {
        return Database::getInstance();
    }

    /** GET /api/v1/statuses */
    public function index(): Response
    {
        try {
            $this->requirePermission('workorder', 'index');
            return $this->success($this->cache->getAll());
        } catch (\GaragePro\Exceptions\AuthenticationException $e) {
            return $this->error($e->getMessage(), 'AUTH_ERROR', [], 401);
        } catch (\GaragePro\Exceptions\AuthorizationException $e) {
            throw $e;
        } catch (\Exception $e) {
            return $this->handleInternalError('Status index error', $e);
        }
    }

    /** GET /api/v1/statuses/{status_code} */
    public function show(string $statusCode): Response
    {
        try {
            $this->requirePermission('workorder', 'index');
            $row = $this->cache->getByCode($statusCode);
            if (!$row) {
                return $this->notFound("Status '{$statusCode}' niet gevonden");
            }
            return $this->success($row);
        } catch (\GaragePro\Exceptions\AuthenticationException $e) {
            return $this->error($e->getMessage(), 'AUTH_ERROR', [], 401);
        } catch (\GaragePro\Exceptions\AuthorizationException $e) {
            throw $e;
        } catch (\Exception $e) {
            return $this->handleInternalError('Status show error', $e);
        }
    }

    /** GET /api/v1/statuses/pipeline */
    public function getPipeline(): Response
    {
        try {
            $this->requirePermission('workorder', 'index');
            $all = $this->cache->getAll();
            $pipeline = array_map(function (array $row): array {
                $transitions = $row['can_transition_to'];
                if (is_string($transitions)) {
                    $transitions = json_decode($transitions, true) ?? [];
                }
                return [
                    'status_code'       => $row['status_code'],
                    'display_name'      => $row['display_name'],
                    'sort_order'        => (int) $row['sort_order'],
                    'is_active'         => (bool) $row['is_active'],
                    'requires_approval' => (bool) $row['requires_approval'],
                    'can_transition_to' => (array) $transitions,
                    'transition_count'  => count((array) $transitions),
                ];
            }, $all);
            return $this->success($pipeline);
        } catch (\GaragePro\Exceptions\AuthenticationException $e) {
            return $this->error($e->getMessage(), 'AUTH_ERROR', [], 401);
        } catch (\GaragePro\Exceptions\AuthorizationException $e) {
            throw $e;
        } catch (\Exception $e) {
            return $this->handleInternalError('Status pipeline error', $e);
        }
    }

    /** GET /api/v1/statuses/transitions/{from_status} */
    public function getTransitions(string $fromStatus): Response
    {
        try {
            $this->requirePermission('workorder', 'index');

            $fromDef = $this->cache->getByCode($fromStatus);
            if (!$fromDef || !($fromDef['is_active'] ?? false)) {
                return $this->notFound("Status '{$fromStatus}' niet gevonden of inactief");
            }

            $targetCodes = $this->cache->getTransitions($fromStatus);

            $targets = [];
            foreach ($targetCodes as $code) {
                $def = $this->cache->getByCode($code);
                if ($def && ($def['is_active'] ?? false)) {
                    $targets[] = [
                        'status_code'       => $def['status_code'],
                        'display_name'      => $def['display_name'],
                        'requires_approval' => (bool) $def['requires_approval'],
                        'sort_order'        => (int) $def['sort_order'],
                    ];
                }
            }
            usort($targets, fn($a, $b) => $a['sort_order'] <=> $b['sort_order']);

            return $this->success(['from_status' => $fromStatus, 'transitions' => $targets]);
        } catch (\GaragePro\Exceptions\AuthenticationException $e) {
            return $this->error($e->getMessage(), 'AUTH_ERROR', [], 401);
        } catch (\GaragePro\Exceptions\AuthorizationException $e) {
            throw $e;
        } catch (\Exception $e) {
            return $this->handleInternalError('Status transitions error', $e);
        }
    }

    /** GET /api/v1/statuses/buttons/{workorder_id} */
    public function getStatusButtons(int $workorderId): Response
    {
        try {
            $this->requirePermission('workorder', 'index');
            $db = $this->db();

            $stmt = $db->prepare('SELECT id, workorder_number, status FROM workorders WHERE id = ?');
            $stmt->execute([$workorderId]);
            $workorder = $stmt->fetch(\PDO::FETCH_ASSOC);
            if (!$workorder) {
                return $this->notFound("Werkbon #{$workorderId} niet gevonden");
            }

            $currentStatus = $workorder['status'];
            $targetCodes   = $this->cache->getTransitions($currentStatus);

            $buttons = [];
            foreach ($targetCodes as $code) {
                $def = $this->cache->getByCode($code);
                if ($def && ($def['is_active'] ?? false)) {
                    $buttons[] = [
                        'to_status'         => $def['status_code'],
                        'label'             => $def['display_name'],
                        'requires_approval' => (bool) $def['requires_approval'],
                        'sort_order'        => (int) $def['sort_order'],
                    ];
                }
            }
            usort($buttons, fn($a, $b) => $a['sort_order'] <=> $b['sort_order']);

            $stmt2 = $db->prepare(
                "SELECT COUNT(*) FROM workorder_revisions WHERE workorder_id = ? AND status = 'pending'"
            );
            $stmt2->execute([$workorderId]);
            $pendingRevisions = (int) $stmt2->fetchColumn();

            return $this->success([
                'workorder_id'      => $workorderId,
                'workorder_number'  => $workorder['workorder_number'],
                'current_status'    => $currentStatus,
                'pending_revisions' => $pendingRevisions,
                'buttons'           => $pendingRevisions > 0 ? [] : $buttons,
                'blocked_reason'    => $pendingRevisions > 0
                    ? 'Er zijn openstaande herzieningsverzoeken die eerst goedgekeurd of afgewezen moeten worden.'
                    : null,
            ]);
        } catch (\GaragePro\Exceptions\AuthenticationException $e) {
            return $this->error($e->getMessage(), 'AUTH_ERROR', [], 401);
        } catch (\GaragePro\Exceptions\AuthorizationException $e) {
            throw $e;
        } catch (\Exception $e) {
            return $this->handleInternalError('Status buttons error', $e);
        }
    }

    /**
     * POST /api/v1/statuses/cache/clear
     * Vereist: admin — gooit de APCu cache weg zodat volgende GET DB herleest.
     */
    public function clearCache(): Response
    {
        try {
            $this->requireRole('admin');
            $this->cache->invalidate();
            return $this->success(['message' => 'Status cache geleegd']);
        } catch (\GaragePro\Exceptions\AuthenticationException $e) {
            return $this->error($e->getMessage(), 'AUTH_ERROR', [], 401);
        } catch (\GaragePro\Exceptions\AuthorizationException $e) {
            throw $e;
        }
    }

    /**
     * GET /api/v1/status-registry
     *
     * Geeft alle actieve statussen met label, kleur en timer-trigger vlag.
     * Frontend gebruikt dit om de dropdown dynamisch te vullen i.p.v. hardcoded.
     */
    public function registry(): Response
    {
        try {
            $this->requirePermission('status', 'index');

            $statuses = $this->cache->getAll();

            // Timer-trigger statussen (front-end info)
            $timerStart = ['WERKEN_GESTART', 'VERDER_WERKEN'];
            $timerStop  = [
                'WACHT_ONDERDELEN', 'WACHT_GOEDKEURING', 'WERKEN_IN_PAUZE',
                'BIJKOMENDE_DIAGNOSE', 'KWALITEITSCONTROLE', 'AFGEWERKT',
                'KLAAR', 'AFGELEVERD', 'GEFACTUREERD', 'GEANNULEERD',
            ];

            $registry = array_map(function (array $s) use ($timerStart, $timerStop): array {
                $code = $s['status_code'] ?? $s['code'] ?? '';
                return [
                    'code'        => $code,
                    'label'       => $s['label']        ?? $code,
                    'color'       => $s['color']        ?? '#6b7280',
                    'bg_color'    => $s['bg_color']     ?? '#f1f5f9',
                    'sort_order'  => (int)($s['sort_order'] ?? 0),
                    'timer_start' => in_array($code, $timerStart, true),
                    'timer_stop'  => in_array($code, $timerStop, true),
                ];
            }, $statuses);

            usort($registry, fn($a, $b) => $a['sort_order'] <=> $b['sort_order']);

            return $this->success([
                'statuses' => $registry,
                'total'    => count($registry),
            ]);
        } catch (\GaragePro\Exceptions\AuthenticationException $e) {
            return $this->error($e->getMessage(), 'AUTH_ERROR', [], 401);
        } catch (\GaragePro\Exceptions\AuthorizationException $e) {
            throw $e;
        } catch (\Exception $e) {
            return $this->handleInternalError('Status registry error', $e);
        }
    }
}
