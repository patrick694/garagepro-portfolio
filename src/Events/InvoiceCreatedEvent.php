<?php

declare(strict_types=1);

namespace GaragePro\Events;

class InvoiceCreatedEvent implements EventInterface
{
    public function __construct(
        private int $invoiceId,
        private string $type,
        private int $customerId,
        private array $data = [],
    ) {
    }

    public function getName(): string
    {
        return 'invoice.created';
    }

    public function getData(): array
    {
        return [
            'invoice_id' => $this->invoiceId,
            'type' => $this->type,
            'customer_id' => $this->customerId,
            ...$this->data,
        ];
    }
}
