<?php

namespace Modules\Community\Application\Services;

use App\Models\User;
use Modules\Community\Application\Events\MakerFollowed;
use Modules\Community\Domain\Exceptions\CommunityRuleViolation;
use Modules\Community\Infrastructure\Persistence\MakerFollow;
use Modules\Identity\Application\Contracts\MakerSummary;

/**
 * Following Makers (§34, decision 56.8): new followers only while the Maker allows it;
 * when the Maker turns following off, existing followers stay and may still unfollow.
 */
final class FollowService
{
    public function follow(MakerSummary $maker, User $user): void
    {
        if ($maker->userUuid === $user->uuid) {
            throw CommunityRuleViolation::ownProfile();
        }
        if ($this->isFollowing($maker->uuid, $user)) {
            return; // idempotent
        }
        if (! $maker->followEnabled || ! $maker->isApproved) {
            throw CommunityRuleViolation::followingDisabled();
        }

        $created = MakerFollow::query()->insertOrIgnore(['maker_profile_uuid' => $maker->uuid, 'user_uuid' => $user->uuid, 'created_at' => now()]);
        if ($created === 1) {
            MakerFollowed::dispatch($maker->uuid, $user->uuid, $user->name);
        }
    }

    public function unfollow(MakerSummary $maker, User $user): void
    {
        MakerFollow::query()->where('maker_profile_uuid', $maker->uuid)->where('user_uuid', $user->uuid)->delete();
    }

    public function isFollowing(string $makerUuid, ?User $user): bool
    {
        return $user !== null && MakerFollow::query()->where('maker_profile_uuid', $makerUuid)->where('user_uuid', $user->uuid)->exists();
    }

    public function followersCount(string $makerUuid): int
    {
        return MakerFollow::query()->where('maker_profile_uuid', $makerUuid)->count();
    }

    /** @return list<string> Makers the user follows, most recent first */
    public function followedBy(User $user): array
    {
        return MakerFollow::query()->where('user_uuid', $user->uuid)->latest('created_at')->pluck('maker_profile_uuid')->all();
    }
}
