<?php

namespace Modules\Community\Domain\Exceptions;

use DomainException;

/** Community rules; rendered as 409 with a translated message (lang/{uk,en}/domain.php, community.*). */
final class CommunityRuleViolation extends DomainException
{
    /** @param array<string, string|int> $params */
    private function __construct(string $message, public readonly string $key, public readonly array $params = [])
    {
        parent::__construct($message);
    }

    public static function makerNotApproved(): self
    {
        return new self('Only approved makers can post.', 'community.maker_not_approved');
    }

    public static function followingDisabled(): self
    {
        return new self('This maker does not accept new followers.', 'community.following_disabled');
    }

    public static function ownProfile(): self
    {
        return new self('Makers cannot follow themselves.', 'community.own_profile');
    }

    public static function notYourProduct(): self
    {
        return new self('A post can only show one of your own products.', 'community.not_your_product');
    }

    public static function tooManyImages(int $max): self
    {
        return new self("A post can have at most {$max} images.", 'community.too_many_images', ['max' => $max]);
    }

    public static function hidden(): self
    {
        return new self('This post is hidden by the moderators.', 'community.hidden');
    }
}
