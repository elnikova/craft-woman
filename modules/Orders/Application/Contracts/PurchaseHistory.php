<?php

namespace Modules\Orders\Application\Contracts;

/** Orders' read interface for Reviews: what a customer has actually received. */
interface PurchaseHistory
{
    /** A delivered (or, for digital goods, completed) order line with this product. */
    public function hasReceivedProduct(string $userUuid, string $productUuid): bool;
}
