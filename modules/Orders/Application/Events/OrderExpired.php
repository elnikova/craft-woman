<?php

namespace Modules\Orders\Application\Events;

use Illuminate\Foundation\Events\Dispatchable;

/** An unpaid online order was cancelled because its payment window passed. */
final class OrderExpired
{
    use Dispatchable;

    public function __construct(
        public readonly string $orderNumber,
        public readonly string $userUuid,
        public readonly string $paymentDueAt,
    ) {}
}
