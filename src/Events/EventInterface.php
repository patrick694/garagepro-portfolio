<?php

declare(strict_types=1);

namespace GaragePro\Events;

/**
 * Event interface
 */
interface EventInterface
{
    public function getName(): string;
    public function getData(): array;
}
