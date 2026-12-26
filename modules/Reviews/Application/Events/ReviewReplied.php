<?php

namespace Modules\Reviews\Application\Events;

use Illuminate\Foundation\Events\Dispatchable;

/** The Maker answered a review for the first time. */
final class ReviewReplied
{
    use Dispatchable;

    public function __construct(
        public readonly string $authorUuid,
        public readonly string $targetKind,
        public readonly string $targetName,
        public readonly string $targetPath,
        public readonly string $makerName,
    ) {}
}
