<?php

declare(strict_types=1);

namespace GaragePro\Jobs;

use GaragePro\Services\CarPassService;

/**
 * Stuurt een werkorder asynchroon naar CarPass.
 * Gebruik: JobQueue::dispatch(new SubmitCarPassJob($workorderId));
 */
final class SubmitCarPassJob extends AbstractJob
{
    public function __construct(private int $workorderId)
    {
    }

    public function getQueue(): string
    {
        return 'carpass';
    }
    public function getMaxAttempts(): int
    {
        return 3;
    }

    public function handle(): void
    {
        $service = new CarPassService();
        $result  = $service->submitObservation($this->workorderId);

        if (!($result['success'] ?? false)) {
            throw new \RuntimeException(
                'CarPass verzending mislukt: ' . ($result['error'] ?? 'onbekende fout')
            );
        }
    }

    public function toPayload(): array
    {
        return ['workorder_id' => $this->workorderId];
    }

    public static function fromPayload(array $p): static
    {
        return new static((int) $p['workorder_id']);
    }
}
