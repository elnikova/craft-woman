<?php

namespace Modules\Reviews\Application\Contracts;

use Modules\Reviews\Domain\ReviewTargetType;

/** Finds review targets and checks eligibility through the owning modules' contracts. */
interface ReviewTargets
{
    public function find(ReviewTargetType $type, string $uuid): ?ReviewTarget;

    /**
     * @param  list<array{0: ReviewTargetType, 1: string}>  $refs
     * @return array<string, ReviewTarget> keyed by "type:uuid"
     */
    public function many(array $refs): array;

    /** Bought and received the product, enrolled in the course, or attended the workshop (§31). */
    public function isEligible(string $userUuid, ReviewTarget $target): bool;
}
