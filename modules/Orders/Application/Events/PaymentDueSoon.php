<?php

namespace Modules\Orders\Application\Events;

use Illuminate\Foundation\Events\Dispatchable;

/** An unpaid online order is close to its payment deadline (sent once per order). */
final class PaymentDueSoon
{
    use Dispatchable;

    public function __construct(
        public readonly string $orderNumber,
        public readonly string $userUuid,
        public readonly string $paymentDueAt,
    ) {}
}
