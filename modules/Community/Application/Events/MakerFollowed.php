<?php

namespace Modules\Community\Application\Events;

use Illuminate\Foundation\Events\Dispatchable;

/** Someone started following a Maker (not sent again on a repeated follow). */
final class MakerFollowed
{
    use Dispatchable;

    public function __construct(
        public readonly string $makerProfileUuid,
        public readonly string $followerUuid,
        public readonly string $followerName,
    ) {}
}
