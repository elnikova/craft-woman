<?php

namespace Modules\Reviews\Domain;

/** What can be reviewed (domain-rules.md §30). */
enum ReviewTargetType: string
{
    case Product = 'product';
    case Course = 'course';
    case Workshop = 'workshop';

    /** Public page of the target, without the locale prefix */
    public function path(string $slug): string
    {
        return match ($this) {
            self::Product => "/products/{$slug}",
            self::Course => "/courses/{$slug}",
            self::Workshop => "/workshops/{$slug}",
        };
    }
}
