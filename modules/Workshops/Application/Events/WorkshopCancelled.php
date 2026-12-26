<?php

namespace Modules\Workshops\Application\Events;

use Illuminate\Foundation\Events\Dispatchable;

/** The Maker called the whole workshop off; every held seat was released. */
final class WorkshopCancelled
{
    use Dispatchable;

    /** @param  list<string>  $participantUuids  users whose bookings were cancelled */
    public function __construct(
        public readonly string $workshopName,
        public readonly string $slug,
        public readonly string $reason,
        public readonly array $participantUuids,
    ) {}
}
