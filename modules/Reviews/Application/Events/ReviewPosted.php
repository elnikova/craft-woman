<?php

namespace Modules\Reviews\Application\Events;

use Illuminate\Foundation\Events\Dispatchable;

/** A customer published a new review (not an edit). */
final class ReviewPosted
{
    use Dispatchable;

    public function __construct(
        public readonly string $reviewUuid,
        public readonly string $targetKind,
        public readonly string $targetName,
        public readonly string $makerProfileUuid,
        public readonly string $authorName,
        public readonly int $rating,
    ) {}
}
