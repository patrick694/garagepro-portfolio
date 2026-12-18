<?php

declare(strict_types=1);

namespace GaragePro\Controllers;

use GaragePro\Core\Controller;
use GaragePro\Core\Request;
use GaragePro\Core\Response;
use GaragePro\Services\InAppNotificationService;

/**
 * InAppNotificationController — API endpoints voor in-app notificaties
 */
class InAppNotificationController extends Controller
{
    private InAppNotificationService $service;

    public function __construct(?Request $request = null)
    {
        parent::__construct($request);
        $this->service = new InAppNotificationService();
    }

    /**
     * GET /api/v1/notifications
     * Haal notificaties op voor de ingelogde gebruiker.
     * Query params: limit, offset, module
     */
    public function index(): Response
    {
        $payload = $this->requirePermission('notification', 'show');
        $userId = (int)($payload['user_id'] ?? 0);

        $limit = (int)($this->getRequest()->getQuery('limit') ?? 50);
        $offset = (int)($this->getRequest()->getQuery('offset') ?? 0);
        $module = $this->getRequest()->getQuery('module');

        $limit = min(max($limit, 1), 100);
        $offset = max($offset, 0);

        $result = $this->service->getForUser($userId, $limit, $offset, $module);
        return $this->success($result);
    }

    /**
     * GET /api/v1/notifications/unread-count
     */
    public function unreadCount(): Response
    {
        $payload = $this->requirePermission('notification', 'show');
        $userId = (int)($payload['user_id'] ?? 0);

        $count = $this->service->getUnreadCount($userId);
        return $this->success(['unread_count' => $count]);
    }

    /**
     * PATCH /api/v1/notifications/{id}/read
     */
    public function markRead(): Response
    {
        $payload = $this->requirePermission('notification', 'show');
        $userId = (int)($payload['user_id'] ?? 0);
        if ($unknownError = $this->unknownFieldsError($this->getRequest()->getJson(), [])) {
            return $unknownError;
        }
        $id = (int)$this->getRequest()->getParam('id');

        $result = $this->service->markRead($id, $userId);
        if (!$result) {
            return $this->error('Notificatie niet gevonden of al gelezen', 'NOT_FOUND', [], 404);
        }
        return $this->success(['message' => 'Notificatie gelezen']);
    }

    /**
     * POST /api/v1/notifications/mark-all-read
     */
    public function markAllRead(): Response
    {
        $payload = $this->requirePermission('notification', 'show');
        $userId = (int)($payload['user_id'] ?? 0);
        if ($unknownError = $this->unknownFieldsError($this->getRequest()->getJson(), [])) {
            return $unknownError;
        }

        $count = $this->service->markAllRead($userId);
        return $this->success(['message' => "{$count} notificaties als gelezen gemarkeerd"]);
    }

    /**
     * DELETE /api/v1/notifications/{id}
     */
    public function delete(): Response
    {
        $payload = $this->requirePermission('notification', 'show');
        $userId = (int)($payload['user_id'] ?? 0);
        if ($unknownError = $this->unknownFieldsError($this->getRequest()->getJson(), [])) {
            return $unknownError;
        }
        $id = (int)$this->getRequest()->getParam('id');

        $deleted = $this->service->delete($id, $userId);
        if (!$deleted) {
            return $this->error('Notificatie niet gevonden', 'NOT_FOUND', [], 404);
        }
        return $this->success(['message' => 'Notificatie verwijderd']);
    }

    /**
     * POST /api/v1/notifications/generate
     * Genereer automatische notificaties (admin only).
     */
    public function generate(): Response
    {
        $payload = $this->requirePermission('notification', 'show');
        $role = $payload['role'] ?? '';
        if ($role !== 'admin') {
            return $this->error('Alleen admin kan notificaties genereren', 'FORBIDDEN', [], 403);
        }
        if ($unknownError = $this->unknownFieldsError($this->getRequest()->getJson(), [])) {
            return $unknownError;
        }

        $stats = $this->service->generateAutoNotifications();
        return $this->success(['message' => 'Notificaties gegenereerd', 'stats' => $stats]);
    }

    /**
     * POST /api/v1/notifications/cleanup
     * Verwijder oude gelezen notificaties (admin only).
     */
    public function cleanup(): Response
    {
        $payload = $this->requirePermission('notification', 'show');
        $role = $payload['role'] ?? '';
        if ($role !== 'admin') {
            return $this->error('Alleen admin kan cleanup uitvoeren', 'FORBIDDEN', [], 403);
        }

        $body = $this->getRequest()->getJson();
        if ($unknownError = $this->unknownFieldsError($body, ['days_old'])) {
            return $unknownError;
        }
        $daysOld = (int)($body['days_old'] ?? 30);
        $daysOld = max($daysOld, 7);

        $deleted = $this->service->cleanup($daysOld);
        return $this->success(['message' => "{$deleted} oude notificaties verwijderd"]);
    }
}
