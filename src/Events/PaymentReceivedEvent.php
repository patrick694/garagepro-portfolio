<?php

declare(strict_types=1);

namespace GaragePro\Events;

class PaymentReceivedEvent implements EventInterface
{
    public function __construct(
        private int $invoiceId,
        private float $amount,
        private string $method,
        private array $data = [],
    ) {
    }

    public function getName(): string
    {
        return 'payment.received';
    }

    public function getData(): array
    {
        return [
            'invoice_id' => $this->invoiceId,
            'amount' => $this->amount,
            'method' => $this->method,
            ...$this->data,
        ];
    }
}
