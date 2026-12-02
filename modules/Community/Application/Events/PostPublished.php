<?php

namespace Modules\Community\Application\Events;

use Illuminate\Foundation\Events\Dispatchable;

/** A Maker published a post; their followers hear about it. */
final class PostPublished
{
    use Dispatchable;

    /** @param  list<string>  $followerUuids */
    public function __construct(
        public readonly string $postUuid,
        public readonly string $makerName,
        public readonly string $excerpt,
        public readonly array $followerUuids,
    ) {}
}
