<?php

namespace Modules\Orders\Application\Events;

use Illuminate\Foundation\Events\Dispatchable;

/** One Maker's part of an order was cancelled by the Maker or by the customer (not by expiry). */
final class OrderGroupCancelled
{
    use Dispatchable;

    public const BY_MAKER = 'maker';

    public const BY_CUSTOMER = 'customer';

    /**
     * @param  'maker'|'customer'  $cancelledBy
     * @param  bool  $wasPaid  the Maker is told only about orders that reached them (paid or payment on delivery)
     */
    public function __construct(
        public readonly string $orderNumber,
        public readonly string $buyerUuid,
        public readonly string $makerProfileUuid,
        public readonly string $makerName,
        public readonly string $cancelledBy,
        public readonly string $reason,
        public readonly bool $wasPaid,
    ) {}
}
