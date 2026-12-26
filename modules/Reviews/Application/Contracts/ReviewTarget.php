<?php

namespace Modules\Reviews\Application\Contracts;

use Modules\Reviews\Domain\ReviewTargetType;

/** The reviewed product, course or workshop as Reviews sees it. */
final readonly class ReviewTarget
{
    public function __construct(
        public ReviewTargetType $type,
        public string $uuid,
        public string $makerProfileUuid,
        public string $name,
        public string $slug,
        public ?string $imageUrl,
    ) {}

    public function path(): string
    {
        return $this->type->path($this->slug);
    }
}
