<?php

declare(strict_types=1);

namespace GaragePro\Jobs;

abstract class AbstractJob implements JobInterface
{
    public function getQueue(): string
    {
        return 'default';
    }
    public function getMaxAttempts(): int
    {
        return 3;
    }
}
