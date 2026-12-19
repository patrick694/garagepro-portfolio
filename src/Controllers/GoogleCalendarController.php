<?php

declare(strict_types=1);

namespace GaragePro\Controllers;

use GaragePro\Core\Controller;
use GaragePro\Core\Response;
use GaragePro\Services\GoogleCalendarService;

/**
 * GoogleCalendarController — handles Google Calendar OAuth2 and sync endpoints
 */
class GoogleCalendarController extends Controller
{
    private GoogleCalendarService $gcal;

    public function __construct(?\GaragePro\Core\Request $request = null)
    {
        parent::__construct($request);
        $this->gcal = new GoogleCalendarService();
    }

    /**
     * GET /api/v1/google/status
     * Check if current user has Google Calendar connected
     */
    public function status(): Response
    {
        $payload = $this->requirePermission('google', 'status');
        $userId = (int) $payload['user_id'];

        $connected = $this->gcal->isConnected($userId);

        return $this->success([
            'connected' => $connected,
            'email'     => $connected ? ($payload['email'] ?? 'info@garagepro.local') : null,
        ]);
    }

    /**
     * GET /api/v1/google/auth
     * Returns the Google OAuth2 authorization URL
     */
    public function auth(): Response
    {
        $payload = $this->requirePermission('google', 'auth');
        $userId = (int) $payload['user_id'];

        // Binder-cookie: alleen deze browser kan de callback daarna
        // afronden (account-linking CSRF-bescherming). HttpOnly +
        // SameSite=Lax zodat de top-level redirect van Google de
        // cookie meestuurt, maar cross-site POSTs niet.
        $binder = bin2hex(random_bytes(32));
        $secure = str_starts_with(
            (string) (\GaragePro\Config\Config::getInstance()->get('google.app_url', '')),
            'https://'
        ) || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
        setcookie('gp_google_oauth_binder', $binder, [
            'expires' => time() + 600,
            'path' => '/api/v1/google',
            'httponly' => true,
            'samesite' => 'Lax',
            'secure' => $secure,
        ]);

        $authUrl = $this->gcal->getAuthUrl($userId, $binder);

        return $this->success([
            'auth_url' => $authUrl,
        ]);
    }

    /**
     * GET /api/v1/google/callback?code=...&state=...
     * Google redirects here after user authorizes.
     * Stores tokens, then redirects back to the frontend.
     */
    public function callback(): Response
    {
        // Callback is publiek (Google-redirect): rate-limit per IP
        // tegen state/code-brute-force.
        $ip = \GaragePro\Utils\SecurityHelper::getClientIp();
        [$allowed] = \GaragePro\Utils\RateLimiter::check(
            "google-callback:{$ip}",
            20,
            600,
            failClosed: true
        );
        if (!$allowed) {
            $this->redirectToFrontend('error', 'Te veel pogingen. Probeer later opnieuw.');
            return $this->success();
        }
        $code = $this->request->getQuery('code');
        $state = $this->request->getQuery('state');  // user_id
        $error = $this->request->getQuery('error');

        // Google error (user denied access)
        if ($error) {
            $this->redirectToFrontend('error', 'Toegang geweigerd');
            return $this->success(); // Won't reach here due to redirect
        }

        if (!$code || !$state) {
            $this->redirectToFrontend('error', 'Ongeldige callback parameters');
            return $this->success();
        }

        // Eenmalige server-side state + binder-cookie (CSRF).
        $binder = is_string($_COOKIE['gp_google_oauth_binder'] ?? null)
            ? $_COOKIE['gp_google_oauth_binder'] : '';
        $userId = $this->gcal->consumeState($state, $binder);
        setcookie('gp_google_oauth_binder', '', [
            'expires' => time() - 3600,
            'path' => '/api/v1/google',
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
        if (!$userId) {
            $this->redirectToFrontend('error', 'Ongeldige of verlopen state parameter');
            return $this->success();
        }

        $result = $this->gcal->handleCallback($code, $userId);

        if ($result) {
            $this->redirectToFrontend('success', 'Google Agenda gekoppeld!');
        } else {
            $this->redirectToFrontend('error', 'Koppeling mislukt');
        }

        return $this->success();
    }

    /**
     * POST /api/v1/google/sync
     * Sync all planning items to Google Calendar
     */
    public function syncAll(): Response
    {
        $payload = $this->requirePermission('google', 'sync');
        $userId = (int) $payload['user_id'];
        if ($unknownError = $this->unknownFieldsError($this->request->getJson(), [])) {
            return $unknownError;
        }

        $result = $this->gcal->syncAll($userId);

        if (!$result['success']) {
            return $this->error($result['error'] ?? 'Sync mislukt', 'SYNC_ERROR');
        }

        return $this->success([
            'synced' => $result['synced'],
            'failed' => $result['failed'],
            'total'  => $result['total'],
            'message' => "{$result['synced']} van {$result['total']} items gesynchroniseerd naar Google Agenda",
        ]);
    }

    /**
     * POST /api/v1/google/sync/{id}
     * Sync a single planning item to Google Calendar
     */
    public function syncOne(): Response
    {
        $payload = $this->requirePermission('google', 'sync');
        $userId = (int) $payload['user_id'];
        if ($unknownError = $this->unknownFieldsError($this->request->getJson(), [])) {
            return $unknownError;
        }
        $itemId = (int) $this->request->getParam('id');

        $item = \GaragePro\Core\Database::fetchOne(
            "SELECT * FROM planning_items WHERE id = ?",
            [$itemId]
        );

        if (!$item) {
            return $this->notFound('Planning item niet gevonden');
        }

        $eventId = $this->gcal->syncPlanningItem($userId, $item);

        if ($eventId) {
            return $this->success([
                'google_event_id' => $eventId,
                'message' => 'Gesynchroniseerd naar Google Agenda',
            ]);
        }

        return $this->error('Item synchroniseren mislukt', 'SYNC_ERROR');
    }

    /**
     * POST /api/v1/google/import
     * Import events from Google Calendar into planning
     * Body: { dateFrom: "2026-02-01", dateTo: "2026-02-28" }
     */
    public function import(): Response
    {
        $payload = $this->requirePermission('google', 'import');
        $userId = (int) $payload['user_id'];

        $body = $this->request->getJson();
        if ($unknownError = $this->unknownFieldsError($body, ['dateFrom', 'dateTo'])) {
            return $unknownError;
        }
        $dateFrom = $body['dateFrom'] ?? date('Y-m-01');
        $dateTo = $body['dateTo'] ?? date('Y-m-t');
        if (!is_string($dateFrom) || !is_string($dateTo)) {
            return $this->error('dateFrom/dateTo moet tekst zijn', 'VALIDATION_ERROR', [], 422);
        }

        $result = $this->gcal->importFromGoogle($userId, $dateFrom, $dateTo);

        if (!$result['success']) {
            return $this->error($result['error'] ?? 'Import mislukt', 'IMPORT_ERROR');
        }

        return $this->success([
            'imported' => $result['imported'],
            'total'    => $result['total'],
            'message'  => "{$result['imported']} afspraken geïmporteerd van Google Agenda",
        ]);
    }

    /**
     * DELETE /api/v1/google/disconnect
     * Disconnect Google Calendar
     */
    public function disconnect(): Response
    {
        $payload = $this->requirePermission('google', 'disconnect');
        $userId = (int) $payload['user_id'];
        if ($unknownError = $this->unknownFieldsError($this->request->getJson(), [])) {
            return $unknownError;
        }

        $this->gcal->disconnect($userId);

        return $this->success([
            'message' => 'Google Agenda ontkoppeld',
        ]);
    }

    /**
     * Redirect to frontend with status
     */
    private function redirectToFrontend(string $status, string $message): void
    {
        $config = \GaragePro\Config\Config::getInstance();
        $frontendUrl = $config->get('google.app_url', 'https://garagepro.local') . '/garagepro/';
        $url = $frontendUrl . '?google_calendar=' . $status . '&message=' . urlencode($message);
        header("Location: {$url}", true, 302);
        exit;
    }
}
