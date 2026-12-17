<?php

declare(strict_types=1);

namespace GaragePro\Services;

use Google\Client as GoogleClient;
use Google\Service\Gmail as GoogleGmail;
use Google\Service\Gmail\Message as GmailMessage;
use Google\Service\Calendar as GoogleCalendar;
use GaragePro\Config\Config;
use GaragePro\Core\Database;
use GaragePro\Core\Service;

/**
 * GmailService — Send emails via Gmail API using existing Google OAuth2 tokens
 *
 * Uses the same Google OAuth2 tokens as GoogleCalendarService.
 * Requires the gmail.send scope to be granted.
 */
class GmailService extends Service
{
    private GoogleClient $client;

    public function __construct()
    {
        parent::__construct();

        $config = Config::getInstance();

        $this->client = new GoogleClient();
        $this->client->setClientId($config->get('google.client_id', ''));
        $this->client->setClientSecret($config->get('google.client_secret', ''));
        $this->client->setApplicationName($config->get('google.application_name', 'GaragePro'));
        $this->client->addScope(GoogleCalendar::CALENDAR);
        $this->client->addScope(GoogleGmail::GMAIL_SEND);
        $this->client->setAccessType('offline');
        $this->client->setPrompt('consent');
        $this->client->setIncludeGrantedScopes(true);

        $redirectUri = $config->get('google.redirect_uri');
        $this->client->setRedirectUri($redirectUri);
    }

    /**
     * Load tokens from DB and configure the client
     */
    private function loadTokens(int $userId): bool
    {
        $row = Database::fetchOne(
            "SELECT * FROM google_calendar_tokens WHERE user_id = ?",
            [$userId]
        );

        if (!$row) {
            return false;
        }

        $this->client->setAccessToken([
            'access_token'  => $row['access_token'],
            'refresh_token' => $row['refresh_token'],
            'token_type'    => $row['token_type'],
            'expires_in'    => max(0, strtotime($row['expires_at']) - time()),
            'created'       => strtotime($row['created_at']),
        ]);

        // Refresh if expired
        if ($this->client->isAccessTokenExpired()) {
            if (empty($row['refresh_token'])) {
                $this->logError("No refresh token for user {$userId}");
                return false;
            }

            $newToken = $this->client->fetchAccessTokenWithRefreshToken($row['refresh_token']);
            if (isset($newToken['error'])) {
                $this->logError('Token refresh failed: ' . ($newToken['error_description'] ?? $newToken['error']));
                return false;
            }

            // Save refreshed tokens
            $expiresAt = date('Y-m-d H:i:s', time() + ($newToken['expires_in'] ?? 3600));
            Database::execute(
                "UPDATE google_calendar_tokens
                 SET access_token = ?, expires_at = ?, updated_at = NOW()
                 WHERE user_id = ?",
                [$newToken['access_token'], $expiresAt, $userId]
            );
        }

        return true;
    }

    /**
     * Check if Gmail sending is available (tokens exist with gmail.send scope)
     */
    public function isAvailable(int $userId): bool
    {
        if (!$this->loadTokens($userId)) {
            return false;
        }

        // Check if the stored scope includes gmail.send
        $row = Database::fetchOne(
            "SELECT scope FROM google_calendar_tokens WHERE user_id = ?",
            [$userId]
        );

        if (!$row) {
            return false;
        }

        return str_contains($row['scope'] ?? '', 'gmail.send');
    }

    /**
     * Send an email via Gmail API
     *
     * @param int    $userId  The authenticated user ID
     * @param string $to      Recipient email address
     * @param string $subject Email subject
     * @param string $body    Email body (plain text)
     * @param string|null $htmlBody  Optional HTML body
     * @return array{success: bool, message_id?: string, error?: string}
     */
    public function sendEmail(
        int $userId,
        string $to,
        string $subject,
        string $body,
        ?string $htmlBody = null
    ): array {
        if (!$this->loadTokens($userId)) {
            return ['success' => false, 'error' => 'Google niet verbonden. Ga naar Instellingen → Integraties om Google opnieuw te koppelen.'];
        }

        try {
            $gmail = new GoogleGmail($this->client);

            // Get the sender email from stored tokens or user's DB record
            $userRow = Database::fetchOne(
                "SELECT email FROM users WHERE id = ?",
                [$userId]
            );
            $fromEmail = $userRow['email'] ?? 'noreply@garagepro.local';

            // Build MIME message
            $mime = $this->buildMimeMessage($fromEmail, $to, $subject, $body, $htmlBody);

            // Encode for Gmail API
            $encodedMessage = rtrim(strtr(base64_encode($mime), '+/', '-_'), '=');

            $message = new GmailMessage();
            $message->setRaw($encodedMessage);

            $sent = $gmail->users_messages->send('me', $message);

            $this->logInfo("Email sent via Gmail", [
                'to' => $to,
                'subject' => $subject,
                'message_id' => $sent->getId(),
                'from' => $fromEmail,
            ]);

            return [
                'success' => true,
                'message_id' => $sent->getId(),
                'from' => $fromEmail,
            ];

        } catch (\Google\Service\Exception $e) {
            $errors = $e->getErrors();
            $reason = $errors[0]['reason'] ?? 'unknown';
            $msg = $errors[0]['message'] ?? $e->getMessage();

            // Check if it's a scope issue
            if ($reason === 'insufficientPermissions' || str_contains($msg, 'gmail.send')) {
                $this->logError("Gmail scope not granted: {$msg}");
                return [
                    'success' => false,
                    'error' => 'Gmail machtiging ontbreekt. Ga naar Instellingen → Integraties → koppel Google opnieuw.',
                    'needs_reauth' => true,
                ];
            }

            $this->logError("Gmail API error: {$msg}");
            return ['success' => false, 'error' => "Gmail fout: {$msg}"];

        } catch (\Exception $e) {
            $this->logError("Gmail send failed: " . $e->getMessage());
            return ['success' => false, 'error' => 'Email verzenden mislukt: ' . $e->getMessage()];
        }
    }

    /**
     * Build a proper MIME message with both plain text and HTML parts
     */
    private function buildMimeMessage(
        string $from,
        string $to,
        string $subject,
        string $textBody,
        ?string $htmlBody = null
    ): string {
        $boundary = md5(uniqid((string)time()));

        $headers = "From: {$from}\r\n";
        $headers .= "To: {$to}\r\n";
        $headers .= "Subject: =?UTF-8?B?" . base64_encode($subject) . "?=\r\n";
        $headers .= "MIME-Version: 1.0\r\n";

        if ($htmlBody) {
            $headers .= "Content-Type: multipart/alternative; boundary=\"{$boundary}\"\r\n";

            $message = $headers . "\r\n";
            $message .= "--{$boundary}\r\n";
            $message .= "Content-Type: text/plain; charset=UTF-8\r\n";
            $message .= "Content-Transfer-Encoding: base64\r\n\r\n";
            $message .= chunk_split(base64_encode($textBody)) . "\r\n";
            $message .= "--{$boundary}\r\n";
            $message .= "Content-Type: text/html; charset=UTF-8\r\n";
            $message .= "Content-Transfer-Encoding: base64\r\n\r\n";
            $message .= chunk_split(base64_encode($htmlBody)) . "\r\n";
            $message .= "--{$boundary}--";
        } else {
            $headers .= "Content-Type: text/plain; charset=UTF-8\r\n";
            $headers .= "Content-Transfer-Encoding: base64\r\n";

            $message = $headers . "\r\n";
            $message .= chunk_split(base64_encode($textBody));
        }

        return $message;
    }
}
