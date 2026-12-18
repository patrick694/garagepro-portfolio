<?php

declare(strict_types=1);

namespace GaragePro\Events;

class GdprErasureEvent implements EventInterface
{
    public function __construct(
        private int $customerId,
        private int $erasedBy,
        private array $data = [],
    ) {
    }

    public function getName(): string
    {
        return 'gdpr.erasure';
    }

    public function getData(): array
    {
        return [
            'customer_id' => $this->customerId,
            'erased_by' => $this->erasedBy,
            ...$this->data,
        ];
    }
}
