<?php

namespace App\Events;

use Illuminate\Foundation\Events\Dispatchable;

/**
 * Shared-kernel event: the published reviews of a target changed, so its rating did too.
 * Dispatched by Reviews inside the review transaction; the module that owns the target stores
 * the denormalized `rating_avg` / `rating_count` (Marketplace, Education, Workshops, Identity for Makers).
 */
final class RatingChanged
{
    use Dispatchable;

    /** @param  'product'|'course'|'workshop'|'maker'  $kind */
    public function __construct(
        public readonly string $kind,
        public readonly string $uuid,
        public readonly ?float $average,
        public readonly int $count,
    ) {}
}
