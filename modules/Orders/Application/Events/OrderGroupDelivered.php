<?php

namespace Modules\Orders\Application\Events;

use Illuminate\Foundation\Events\Dispatchable;

/** One Maker's part of an order reached the customer. */
final class OrderGroupDelivered
{
    use Dispatchable;

    public function __construct(
        public readonly string $orderNumber,
        public readonly string $buyerUuid,
        public readonly string $makerName,
    ) {}
}
