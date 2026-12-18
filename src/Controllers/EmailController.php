<?php

declare(strict_types=1);

namespace GaragePro\Controllers;

use GaragePro\Core\Controller;
use GaragePro\Core\Response;
use GaragePro\Services\GmailService;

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

        $result = $this->gmail->sendEmail($userId, $to, $subject, $body, $html);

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
