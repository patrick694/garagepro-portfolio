<?php

declare(strict_types=1);

namespace GaragePro\Jobs;

use GaragePro\Services\PeppolService;

/**
 * Verzendt een Peppol e-factuur asynchroon.
 * Gebruik: JobQueue::dispatch(new SendPeppolJob($invoiceId));
 */
final class SendPeppolJob extends AbstractJob
{
    public function __construct(private int $invoiceId)
    {
    }

    public function getQueue(): string
    {
        return 'peppol';
    }
    public function getMaxAttempts(): int
    {
        return 3;
    }

    public function handle(): void
    {
        $service = new PeppolService();
        $result  = $service->sendInvoice($this->invoiceId);

        if (!$result['success']) {
            throw new \RuntimeException(
                'Peppol verzending mislukt: ' . ($result['error'] ?? 'onbekende fout')
            );
        }
    }

    public function toPayload(): array
    {
        return ['invoice_id' => $this->invoiceId];
    }

    public static function fromPayload(array $p): static
    {
        return new static((int) $p['invoice_id']);
    }
}
