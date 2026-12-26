<?php

namespace Modules\Workshops\Application\Events;

use Illuminate\Foundation\Events\Dispatchable;

/** A session starts within a day; sent once per session to participants with confirmed seats. */
final class WorkshopStartsSoon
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
