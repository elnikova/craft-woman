<?php

namespace Modules\Workshops\Application\Events;

use Illuminate\Foundation\Events\Dispatchable;

/** A session of a workshop that already has participants moved to another time. */
final class WorkshopRescheduled
{
    use Dispatchable;

    /** @param  list<string>  $participantUuids */
    public function __construct(
        public readonly string $workshopName,
        public readonly string $slug,
        public readonly string $startsAt,
        public readonly string $timezone,
        public readonly array $participantUuids,
    ) {}
}
