<?php

namespace Modules\Orders\Application\Events;

use Illuminate\Foundation\Events\Dispatchable;

/** One Maker's part of an order left the workshop. */
final class OrderGroupShipped
{
    use Dispatchable;

    public function __construct(
        public readonly string $orderNumber,
        public readonly string $buyerUuid,
        public readonly string $makerName,
        public readonly ?string $trackingNumber,
    ) {}
}
