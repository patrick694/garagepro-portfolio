<?php

declare(strict_types=1);

namespace GaragePro\Controllers;

use GaragePro\Core\Controller;
use GaragePro\Core\Response;
use GaragePro\Services\NotificationService;

/**
 * NotificationController — Automated notification endpoints
 *
 * POST /api/v1/notifications/process-reminders  — Cron: verwerk keuring herinneringen
 * POST /api/v1/notifications/werkorder-status    — Stuur werkorder status email
 * GET  /api/v1/notifications/history/{type}/{id} — Bekijk notificatie-history
 * GET  /api/v1/notifications/log                 — Bekijk alle notificaties
 */
class NotificationController extends Controller
{
    private NotificationService $notifications;

    public function __construct(?\GaragePro\Core\Request $request = null)
    {
        parent::__construct($request);
        $this->notifications = new NotificationService();
    }

    /**
     * POST /api/v1/notifications/process-reminders
     *
     * Verwerk keuring herinneringen (aangeroepen door cron job).
     * Kan ook handmatig getriggerd worden door admin.
     *
     * Beveiligd met cron secret OF admin auth token.
     */
    public function processReminders(): Response
    {
        // Accept either cron secret or auth token
        if (!$this->verifyCronOrAuth()) {
            return $this->forbidden('Geen toegang — ongeldige cron key of auth token');
        }

        try {
            $stats = $this->notifications->processReminders();

            return $this->success([
                'message'  => "Keuring herinneringen verwerkt: {$stats['sent']} verstuurd, {$stats['skipped']} overgeslagen, {$stats['errors']} fouten",
                'sent'     => $stats['sent'],
                'skipped'  => $stats['skipped'],
                'errors'   => $stats['errors'],
                'details'  => $stats['details'],
            ]);
        } catch (\Exception $e) {
            return $this->handleInternalError('Herinneringen verwerken mislukt', $e);
        }
    }

    /**
     * POST /api/v1/notifications/werkorder-status
     *
     * Stuur een werkorder status email naar de klant.
     *
     * Body:
     * {
     *   "werkorder_id": 123,
     *   "new_status": "IN_PROGRESS",
     *   "old_status": "OPEN"           (optional)
     * }
     */
    public function werkorderStatus(): Response
    {
        $payload = $this->requireAuth();

        $data = $this->request->getJson();

        $werkorderId = (int) ($data['werkorder_id'] ?? 0);
        $newStatus = trim($data['new_status'] ?? '');
        $oldStatus = !empty($data['old_status']) ? trim($data['old_status']) : null;

        if ($werkorderId <= 0) {
            return $this->error('werkorder_id is verplicht', 'VALIDATION_ERROR', [], 422);
        }

        if (empty($newStatus)) {
            return $this->error('new_status is verplicht', 'VALIDATION_ERROR', [], 422);
        }

        $validStatuses = ['OPEN', 'IN_PROGRESS', 'WAITING_PARTS', 'WAITING_APPROVAL', 'COMPLETED', 'INVOICED', 'CANCELLED'];
        if (!in_array($newStatus, $validStatuses)) {
            return $this->error("Ongeldige status: {$newStatus}", 'VALIDATION_ERROR', [], 422);
        }

        try {
            $result = $this->notifications->sendWerkorderStatusEmail($werkorderId, $newStatus, $oldStatus);

            if ($result['success']) {
                return $this->success([
                    'message' => $result['message'],
                ]);
            }

            return $this->error($result['error'] ?? 'Verzenden mislukt', 'SEND_FAILED', [], 500);
        } catch (\Exception $e) {
            return $this->handleInternalError('Werkorder status email mislukt', $e);
        }
    }

    /**
     * GET /api/v1/notifications/history/{type}/{id}
     *
     * Bekijk notificatie-history voor een voertuig of werkorder.
     * type = "vehicle" of "workorder"
     */
    public function history(): Response
    {
        $this->requireAuth();

        $type = $this->request->getParam('type', '');
        $id = (int) $this->request->getParam('id', 0);

        if (!in_array($type, ['vehicle', 'workorder'])) {
            return $this->error('Type moet "vehicle" of "workorder" zijn', 'VALIDATION_ERROR', [], 422);
        }

        if ($id <= 0) {
            return $this->error('ID is verplicht', 'VALIDATION_ERROR', [], 422);
        }

        $history = $this->notifications->getNotificationHistory($type, $id);

        return $this->success([
            'reference_type' => $type,
            'reference_id'   => $id,
            'notifications'  => $history,
            'total'          => count($history),
        ]);
    }

    /**
     * GET /api/v1/notifications/log
     *
     * Bekijk alle recente notificaties (admin).
     */
    public function log(): Response
    {
        $this->requireAuth();

        $limit = (int) ($this->request->getQuery('limit') ?? 50);
        $limit = min($limit, 200);

        $eventType = $this->request->getQuery('type');
        $status = $this->request->getQuery('status');

        $where = '1=1';
        $params = [];

        if ($eventType) {
            $where .= ' AND event_type = ?';
            $params[] = $eventType;
        }
        if ($status) {
            $where .= ' AND status = ?';
            $params[] = strtoupper($status);
        }

        $params[] = $limit;

        $logs = \GaragePro\Core\Database::fetchAll("
            SELECT id, recipient_email, event_type, subject, channel, status, error_message, sent_at, reference_type, reference_id, created_at
            FROM notifications_log
            WHERE {$where}
            ORDER BY created_at DESC
            LIMIT ?
        ", $params) ?: [];

        return $this->success([
            'notifications' => $logs,
            'total'         => count($logs),
        ]);
    }

    // ========================================================================
    // HELPERS
    // ========================================================================

    /**
     * Verifieer cron secret header of admin auth token.
     * Cron jobs sturen: X-Cron-Key: <secret>
     */
    private function verifyCronOrAuth(): bool
    {
        // Check cron key first (for unattended cron jobs)
        $cronKey = $_SERVER['HTTP_X_CRON_KEY'] ?? '';
        $expectedKey = (string) \GaragePro\Config\Config::getInstance()->get('security.cron_secret', '');

        // CRON_SECRET verplicht — geen hardcoded fallback
        if (!empty($cronKey) && !empty($expectedKey) && hash_equals($expectedKey, $cronKey)) {
            return true;
        }

        // Fallback: alleen admin mag handmatig triggeren (niet elke staff-rol)
        try {
            $payload = $this->requireRole('admin');
            return !empty($payload['user_id']);
        } catch (\Exception $e) {
            return false;
        }
    }
}
