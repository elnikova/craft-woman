<?php

namespace Modules\Orders\Infrastructure\Persistence;

use Modules\Orders\Application\Contracts\PurchaseHistory;
use Modules\Orders\Domain\GroupStatus;

final class EloquentPurchaseHistory implements PurchaseHistory
{
    public function hasReceivedProduct(string $userUuid, string $productUuid): bool
    {
        return OrderItem::query()
            ->where('product_uuid', $productUuid)
            ->whereHas('group', fn ($g) => $g
                ->whereIn('status', [GroupStatus::Delivered, GroupStatus::Completed])
                ->whereHas('order', fn ($o) => $o->where('user_uuid', $userUuid)))
            ->exists();
    }
}
