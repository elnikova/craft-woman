<?php

namespace Modules\Workshops\Application\Listeners;

use App\Events\RatingChanged;
use Modules\Workshops\Infrastructure\Persistence\Workshop;

/** Keeps the denormalized rating of a workshop in step with its reviews. */
final class StoreWorkshopRating
{
    public function handle(RatingChanged $event): void
    {
        if ($event->kind !== 'workshop') {
            return;
        }
        Workshop::query()->whereKey($event->uuid)->toBase()->update([
            'rating_avg' => $event->average,
            'rating_count' => $event->count,
        ]);
    }
}
