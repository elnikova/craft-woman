<?php

namespace Modules\Reviews\Domain\Exceptions;

use DomainException;

/** Review rules; rendered as 409 with a translated message (lang/{uk,en}/domain.php, review.*). */
final class ReviewRuleViolation extends DomainException
{
    /** @param array<string, string|int> $params */
    private function __construct(string $message, public readonly string $key, public readonly array $params = [])
    {
        parent::__construct($message);
    }

    public static function notEligible(string $type): self
    {
        return new self("The user cannot review this {$type} yet.", "review.not_eligible_{$type}");
    }

    public static function ownListing(): self
    {
        return new self('Makers cannot review their own listings.', 'review.own_listing');
    }

    public static function hidden(): self
    {
        return new self('A hidden review cannot be edited or answered.', 'review.hidden');
    }
}
