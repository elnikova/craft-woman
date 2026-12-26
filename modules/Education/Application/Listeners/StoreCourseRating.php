<?php

namespace Modules\Education\Application\Listeners;

use App\Events\RatingChanged;
use Modules\Education\Infrastructure\Persistence\Course;

/** Keeps the denormalized rating of a course in step with its reviews. */
final class StoreCourseRating
{
    public function handle(RatingChanged $event): void
    {
        if ($event->kind !== 'course') {
            return;
        }
        Course::query()->whereKey($event->uuid)->toBase()->update([
            'rating_avg' => $event->average,
            'rating_count' => $event->count,
        ]);
    }
}
