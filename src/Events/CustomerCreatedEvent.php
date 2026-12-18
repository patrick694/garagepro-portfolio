<?php

declare(strict_types=1);

namespace GaragePro\Events;

class CustomerCreatedEvent implements EventInterface
{
    public function __construct(
        private int $customerId,
        private string $name,
        private array $data = [],
    ) {
    }

    public function getName(): string
    {
        return 'customer.created';
    }

    public function getData(): array
    {
        return [
            'customer_id' => $this->customerId,
            'name' => $this->name,
            ...$this->data,
        ];
    }
}
