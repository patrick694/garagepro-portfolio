<?php

declare(strict_types=1);

namespace GaragePro\Jobs;

interface JobInterface
{
    public function getQueue(): string;
    public function getMaxAttempts(): int;
    public function handle(): void;
    public function toPayload(): array;
    public static function fromPayload(array $payload): static;
}
