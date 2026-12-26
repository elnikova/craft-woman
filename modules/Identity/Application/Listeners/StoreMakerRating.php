<?php

namespace Modules\Identity\Application\Listeners;

use App\Events\RatingChanged;
use Modules\Identity\Infrastructure\Persistence\MakerProfile;

/** Keeps the denormalized rating of a maker in step with its reviews. */
final class StoreMakerRating
{
    public function handle(RatingChanged $event): void
    {
        if ($event->kind !== 'maker') {
            return;
        }
        MakerProfile::query()->whereKey($event->uuid)->toBase()->update([
            'rating_avg' => $event->average,
            'rating_count' => $event->count,
        ]);
    }
}
