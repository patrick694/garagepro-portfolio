<?php

declare(strict_types=1);

namespace GaragePro\Events;

/**
 * Workorder Updated Event
 */
class WorkorderUpdatedEvent implements EventInterface
{
    public function __construct(
        private int $workorderId,
        private string $status,
        private array $data = [],
    ) {
    }

    public function getName(): string
    {
        return 'workorder.updated';
    }

    public function getData(): array
    {
        return [
            'workorder_id' => $this->workorderId,
            'status' => $this->status,
            ...$this->data,
        ];
    }
}
