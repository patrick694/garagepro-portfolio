<?php

declare(strict_types=1);

namespace GaragePro\Events;

/**
 * Order Created Event
 */
class OrderCreatedEvent implements EventInterface
{
    public function __construct(
        private int $orderId,
        private int $supplierId,
        private int $workorderId,
        private array $data = [],
    ) {
    }

    public function getName(): string
    {
        return 'order.created';
    }

    public function getData(): array
    {
        return [
            'order_id' => $this->orderId,
            'supplier_id' => $this->supplierId,
            'workorder_id' => $this->workorderId,
            ...$this->data,
        ];
    }
}
