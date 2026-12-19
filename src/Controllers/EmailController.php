<?php

declare(strict_types=1);

namespace GaragePro\Controllers;

use GaragePro\Core\Controller;
use GaragePro\Core\Response;
use GaragePro\Core\Database;
use GaragePro\Services\GmailService;
use GaragePro\Utils\RateLimiter;

/**
 * EmailController — Send emails via Gmail API
 *
 * POST /api/v1/email/send         — Send a plain-text or HTML email
 * GET  /api/v1/email/status       — Check if Gmail sending is available
 */
class EmailController extends Controller
{
    private GmailService $gmail;

    public function __construct(?\GaragePro\Core\Request $request = null)
    {
        parent::__construct($request);
        $this->gmail = new GmailService();
    }

    /**
     * GET /api/v1/email/status
     * Check if Gmail is available for the current user
     */
    public function status(): Response
    {
        $payload = $this->requirePermission('email', 'status');
        $userId = (int) $payload['user_id'];

        $available = $this->gmail->isAvailable($userId);

        return $this->success([
            'available' => $available,
            'provider'  => $available ? 'gmail' : null,
            'message'   => $available
                ? 'Gmail verbonden — emails worden verstuurd via Google'
                : 'Gmail niet beschikbaar — koppel Google opnieuw via Instellingen',
        ]);
    }

    /**
     * POST /api/v1/email/send
     * Send an email via Gmail API
     *
     * Body:
     * {
     *   "to": "klant@example.com",
     *   "subject": "Factuur FAC-2026/0001",
     *   "body": "Geachte klant, ...",
     *   "html": "<html>...</html>"  (optional)
     * }
     */
    public function send(): Response
    {
        $payload = $this->requirePermission('email', 'send');
        $userId = (int) $payload['user_id'];

        $data = $this->request->getJson();
        if ($unknownError = $this->unknownFieldsError($data, ['to', 'subject', 'body', 'html'])) {
            return $unknownError;
        }
        foreach (['to', 'subject', 'body', 'html'] as $field) {
            if (isset($data[$field]) && !is_string($data[$field])) {
                return $this->error("{$field} moet tekst zijn", 'VALIDATION_ERROR', [], 422);
            }
        }

        $to = trim($data['to'] ?? '');
        $subject = trim($data['subject'] ?? '');
        $body = $data['body'] ?? '';
        $html = $data['html'] ?? null;

        // Validation
        if (empty($to)) {
            return $this->error('Ontvanger (to) is verplicht', 'VALIDATION_ERROR', [], 422);
        }

        if (!filter_var($to, FILTER_VALIDATE_EMAIL)) {
            return $this->error('Ongeldig email adres', 'VALIDATION_ERROR', [], 422);
        }

        if (empty($subject)) {
            return $this->error('Onderwerp is verplicht', 'VALIDATION_ERROR', [], 422);
        }

        if (empty($body)) {
            return $this->error('Email inhoud is verplicht', 'VALIDATION_ERROR', [], 422);
        }
        // Limieten + header-injectie guard.
        if (preg_match('/[\r\n]/', $subject . $to) === 1 || mb_strlen($subject) > 200) {
            return $this->error('Onderwerp ongeldig of te lang (max 200)', 'VALIDATION_ERROR', [], 422);
        }
        if (mb_strlen($body) > 100000 || ($html !== null && mb_strlen($html) > 200000)) {
            return $this->error('Email inhoud te groot', 'VALIDATION_ERROR', [], 422);
        }
        // Quota per gebruiker: voorkomt spam/misbruik via gekaapt account.
        [$allowed, , $retryAfter] = RateLimiter::check("email-send:{$userId}", 30, 3600, true);
        if (!$allowed) {
            return $this->error('E-maillimiet bereikt (30/uur)', 'RATE_LIMITED', ['retry_after' => $retryAfter], 429)
                ->setHeader('Retry-After', (string) $retryAfter);
        }

        $result = $this->gmail->sendEmail($userId, $to, $subject, $body, $html);
        // Audit-spoor zonder inhoud-PII (alleen lengte + ontvanger).
        try {
            Database::execute(
                "INSERT INTO notifications_log
                    (recipient_email, event_type, subject, body, channel, status, error_message, reference_type, reference_id)
                 VALUES (?, 'manual_email', ?, ?, 'EMAIL', ?, ?, 'user', ?)",
                [
                    $to,
                    mb_substr($subject, 0, 255),
                    '[handmatige e-mail, ' . mb_strlen($body) . ' tekens]',
                    !empty($result['success']) ? 'SENT' : 'FAILED',
                    !empty($result['success']) ? null : mb_substr((string) ($result['error'] ?? ''), 0, 512),
                    $userId,
                ]
            );
        } catch (\Throwable) {
            // Audit mag verzending nooit breken.
        }

        if ($result['success']) {
            return $this->success([
                'message'    => "Email verstuurd naar {$to}",
                'message_id' => $result['message_id'] ?? null,
                'from'       => $result['from'] ?? null,
            ]);
        }

        // Check if re-auth is needed
        if (!empty($result['needs_reauth'])) {
            return $this->error($result['error'] ?? 'Gmail machtiging ontbreekt', 'REAUTH_REQUIRED', [], 403);
        }

        return $this->error($result['error'] ?? 'Email verzenden mislukt', 'EMAIL_SEND_FAILED', [], 500);
    }
}
