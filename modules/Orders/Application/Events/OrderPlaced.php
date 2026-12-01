<?php

namespace Modules\Orders\Application\Events;

use Illuminate\Foundation\Events\Dispatchable;

/** A customer placed an order (online payment pending, or payment on delivery). */
final class OrderPlaced
{
    use Dispatchable;

    /** @param  list<string>  $makerProfileUuids */
    public function __construct(
        public readonly string $orderUuid,
        public readonly string $orderNumber,
        public readonly string $userUuid,
        public readonly bool $payOnline,
        public readonly array $makerProfileUuids,
        public readonly ?string $paymentDueAt = null,
    ) {}
}
