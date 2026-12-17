<?php

declare(strict_types=1);

namespace GaragePro\Events;

/**
 * Order Delivered Event
 */
class OrderDeliveredEvent implements EventInterface
{
    public function __construct(
        private int $orderId,
        private array $data = [],
    ) {
    }

    public function getName(): string
    {
        return 'order.delivered';
    }

    public function getData(): array
    {
        return [
            'order_id' => $this->orderId,
            ...$this->data,
        ];
    }
}
