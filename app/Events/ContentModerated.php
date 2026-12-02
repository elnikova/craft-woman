<?php

namespace App\Events;

use Illuminate\Foundation\Events\Dispatchable;

/**
 * Shared-kernel event: an administrator decided on a Maker profile or one of a Maker's listings.
 * Dispatched by Identity, Marketplace, Education and Workshops; Notifications tells the Maker.
 */
final class ContentModerated
{
    use Dispatchable;

    public const APPROVED = 'approved';

    public const REJECTED = 'rejected';

    public const SUSPENDED = 'suspended';

    /**
     * @param  'maker'|'product'|'course'|'workshop'  $kind
     * @param  'approved'|'rejected'|'suspended'  $decision
     */
    public function __construct(
        public readonly string $kind,
        public readonly string $uuid,
        public readonly string $title,
        public readonly string $makerProfileUuid,
        public readonly string $decision,
        public readonly ?string $note = null,
    ) {}
}
