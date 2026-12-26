<?php

namespace Modules\Community\Application\Events;

use Illuminate\Foundation\Events\Dispatchable;

/** A new comment under a post; the post's author is told unless they wrote it. */
final class PostCommented
{
    use Dispatchable;

    /** @param  list<string>  $recipientUuids */
    public function __construct(
        public readonly string $postUuid,
        public readonly string $commenterName,
        public readonly string $excerpt,
        public readonly array $recipientUuids,
    ) {}
}
