<?php

declare(strict_types=1);

namespace GaragePro\Services;

use GaragePro\Core\Database;
use GaragePro\Core\Logger;

/**
 * EmailService — Wrapper around GmailService for system/cron emails
 *
 * Uses the first admin user's Gmail tokens to send automated emails.
 * Falls back gracefully if Gmail is not configured.
 */
class EmailService
{
    private Logger $logger;
    private ?GmailService $gmail = null;
    private ?int $systemUserId = null;

    public function __construct()
    {
        $this->logger = new Logger('email');
        $this->resolveSystemUser();
    }

    /**
     * Find the admin user whose Gmail tokens we'll use for system emails.
     */
    private function resolveSystemUser(): void
    {
        try {
            // Prefer admin user with active Google tokens
            $row = Database::fetchOne("
                SELECT u.id
                FROM users u
                INNER JOIN google_calendar_tokens gct ON gct.user_id = u.id
                WHERE u.role = 'admin' AND u.is_active = 1
                ORDER BY u.id ASC
                LIMIT 1
            ");

            if ($row) {
                $this->systemUserId = (int)$row['id'];
                $this->gmail = new GmailService();
                return;
            }

            // Fallback: any admin user (but Gmail won't work without tokens)
            $row = Database::fetchOne("
                SELECT id FROM users WHERE role = 'admin' AND is_active = 1 ORDER BY id ASC LIMIT 1
            ");
            if ($row) {
                $this->systemUserId = (int)$row['id'];
            }
        } catch (\Exception $e) {
            $this->logger->error('Failed to resolve system user for email', ['error' => $e->getMessage()]);
        }
    }

    /**
     * Send an email using the system user's Gmail connection.
     *
     * @param string      $to       Recipient email
     * @param string      $subject  Subject line
     * @param string      $html     HTML body
     * @param string|null $text     Optional plain text body
     * @return array{success: bool, error?: string, message_id?: string}
     */
    public function send(string $to, string $subject, string $html, ?string $text = null): array
    {
        if (\GaragePro\Config\DemoMode::enabled()) {
            return ['success' => false, 'error' => 'Uitgaande mail is uitgeschakeld in de demo'];
        }
        if (!$this->systemUserId) {
            $this->logger->warning('Email niet verzonden — geen admin user gevonden', [
                'to' => $to,
                'subject' => $subject,
            ]);
            return [
                'success' => false,
                'error' => 'Geen admin user beschikbaar voor email verzending',
            ];
        }

        if (!$this->gmail) {
            $this->logger->warning('Email niet verzonden — Gmail niet geconfigureerd', [
                'to' => $to,
                'subject' => $subject,
            ]);
            return [
                'success' => false,
                'error' => 'Gmail niet geconfigureerd — koppel Google in Instellingen',
            ];
        }

        try {
            $result = $this->gmail->sendEmail(
                $this->systemUserId,
                $to,
                $subject,
                $text ?? strip_tags($html),
                $html
            );

            if ($result['success']) {
                $this->logger->info('Email verzonden', [
                    'to' => $to,
                    'subject' => $subject,
                    'message_id' => $result['message_id'] ?? null,
                ]);
            } else {
                $this->logger->warning('Email verzenden mislukt', [
                    'to' => $to,
                    'subject' => $subject,
                    'error' => $result['error'] ?? 'Onbekende fout',
                ]);
            }

            return $result;
        } catch (\Exception $e) {
            $this->logger->error('Email exception', [
                'to' => $to,
                'subject' => $subject,
                'error' => $e->getMessage(),
            ]);
            return [
                'success' => false,
                'error' => $e->getMessage(),
            ];
        }
    }
}
