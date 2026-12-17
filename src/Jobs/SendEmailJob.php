<?php
declare(strict_types=1);
namespace GaragePro\Jobs;

use GaragePro\Services\EmailService;

/**
 * Verzendt een e-mail asynchroon.
 * Gebruik: JobQueue::dispatch(new SendEmailJob($to, $subject, $body, $html));
 */
class SendEmailJob extends AbstractJob
{
    public function __construct(
        private string  $to,
        private string  $subject,
        private string  $bodyHtml,
        private string  $bodyText = '',
        private ?string $replyTo  = null,
        private array   $attachments = []
    ) {}

    public function getQueue(): string    { return 'email'; }
    public function getMaxAttempts(): int { return 5; }

    public function handle(): void
    {
        $service = new EmailService();
        $service->send(
            to:          $this->to,
            subject:     $this->subject,
            htmlBody:    $this->bodyHtml,
            textBody:    $this->bodyText,
            replyTo:     $this->replyTo,
            attachments: $this->attachments
        );
    }

    public function toPayload(): array
    {
        return [
            'to'          => $this->to,
            'subject'     => $this->subject,
            'body_html'   => $this->bodyHtml,
            'body_text'   => $this->bodyText,
            'reply_to'    => $this->replyTo,
            'attachments' => $this->attachments,
        ];
    }

    public static function fromPayload(array $p): static
    {
        return new static(
            $p['to'],
            $p['subject'],
            $p['body_html']   ?? '',
            $p['body_text']   ?? '',
            $p['reply_to']    ?? null,
            $p['attachments'] ?? []
        );
    }
}
