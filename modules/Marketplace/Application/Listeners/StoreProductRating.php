<?php

namespace Modules\Marketplace\Application\Listeners;

use App\Events\RatingChanged;
use Modules\Marketplace\Infrastructure\Persistence\Product;

/** Keeps the denormalized rating of a product in step with its reviews. */
final class StoreProductRating
{
    public function handle(RatingChanged $event): void
    {
        if ($event->kind !== 'product') {
            return;
        }
        Product::query()->whereKey($event->uuid)->toBase()->update([
            'rating_avg' => $event->average,
            'rating_count' => $event->count,
        ]);
    }
}
