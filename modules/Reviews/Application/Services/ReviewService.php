<?php

namespace Modules\Reviews\Application\Services;

use App\Events\RatingChanged;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Modules\Identity\Application\Contracts\MakerDirectory;
use Modules\Reviews\Application\Contracts\ReviewTarget;
use Modules\Reviews\Application\Contracts\ReviewTargets;
use Modules\Reviews\Application\Events\ReviewPosted;
use Modules\Reviews\Application\Events\ReviewReplied;
use Modules\Reviews\Domain\Exceptions\ReviewRuleViolation;
use Modules\Reviews\Domain\Rating;
use Modules\Reviews\Domain\ReviewTargetType;
use Modules\Reviews\Infrastructure\Persistence\Review;

/**
 * Reviews and ratings (domain-rules.md §30–32, decisions 56.5 and 56.6).
 *
 * One review per customer per target; the customer may edit or delete it, the Maker may answer it
 * once (and edit the answer), an administrator may hide it. Hidden reviews don't count in ratings.
 */
final class ReviewService
{
    public function __construct(
        private readonly ReviewTargets $targets,
        private readonly MakerDirectory $makers,
    ) {}

    public function target(ReviewTargetType $type, string $uuid): ?ReviewTarget
    {
        return $this->targets->find($type, $uuid);
    }

    /** Published reviews of a target, newest first */
    public function forTarget(ReviewTarget $target, int $perPage = 10): LengthAwarePaginator
    {
        return Review::query()->published()
            ->where('target_type', $target->type)->where('target_uuid', $target->uuid)
            ->with('author:uuid,name')
            ->latest()
            ->paginate($perPage);
    }

    /**
     * @return array{average: float|null, count: int, distribution: array<int, int>}
     */
    public function summary(ReviewTarget $target): array
    {
        $counts = Review::query()->published()
            ->where('target_type', $target->type)->where('target_uuid', $target->uuid)
            ->selectRaw('rating, count(*) as n')->groupBy('rating')
            ->pluck('n', 'rating');

        $distribution = [];
        $sum = 0;
        for ($r = Rating::MAX; $r >= Rating::MIN; $r--) {
            $distribution[$r] = (int) ($counts[$r] ?? 0);
            $sum += $r * $distribution[$r];
        }
        $count = array_sum($distribution);

        return ['average' => Rating::average($sum, $count), 'count' => $count, 'distribution' => $distribution];
    }

    public function mine(User $user, ReviewTarget $target): ?Review
    {
        return Review::query()->where('user_uuid', $user->uuid)
            ->where('target_type', $target->type)->where('target_uuid', $target->uuid)->first();
    }

    /** May the user write (or still edit) a review of this target? */
    public function canReview(User $user, ReviewTarget $target): bool
    {
        return ! $this->isOwner($user, $target) && $this->targets->isEligible($user->uuid, $target);
    }

    /** Create the user's review of the target, or replace the text and rating of the existing one. */
    public function save(User $user, ReviewTarget $target, int $rating, ?string $body): Review
    {
        if ($this->isOwner($user, $target)) {
            throw ReviewRuleViolation::ownListing();
        }
        $existing = $this->mine($user, $target);
        if ($existing?->isHidden()) {
            throw ReviewRuleViolation::hidden();
        }
        if (! $existing && ! $this->targets->isEligible($user->uuid, $target)) {
            throw ReviewRuleViolation::notEligible($target->type->value);
        }

        return DB::transaction(function () use ($user, $target, $rating, $body, $existing) {
            $review = $existing ?? new Review([
                'user_uuid' => $user->uuid,
                'target_type' => $target->type,
                'target_uuid' => $target->uuid,
                'maker_profile_uuid' => $target->makerProfileUuid,
            ]);
            $review->fill(['rating' => $rating, 'body' => filled($body) ? trim($body) : null]);
            if ($existing && $review->isDirty(['rating', 'body'])) {
                $review->edited_at = now();
            }
            $review->save();
            $this->refreshRatings($review);

            if (! $existing) {
                DB::afterCommit(fn () => ReviewPosted::dispatch(
                    $review->uuid, $target->type->value, $target->name, $target->makerProfileUuid, $user->name, $rating,
                ));
            }

            return $review;
        });
    }

    public function delete(Review $review): void
    {
        DB::transaction(function () use ($review) {
            $review->delete();
            $this->refreshRatings($review);
        });
    }

    // ---------- Maker ----------

    /** Reviews of everything the Maker sells, newest first; unanswered first when asked. */
    public function forMaker(string $makerProfileUuid, bool $unansweredOnly = false, int $perPage = 20): LengthAwarePaginator
    {
        return Review::query()->published()
            ->where('maker_profile_uuid', $makerProfileUuid)
            ->when($unansweredOnly, fn ($q) => $q->whereNull('reply'))
            ->with('author:uuid,name')
            ->latest()
            ->paginate($perPage);
    }

    /** Answer (or edit the answer to) a review of one of the Maker's listings. */
    public function reply(Review $review, string $text): Review
    {
        if ($review->isHidden()) {
            throw ReviewRuleViolation::hidden();
        }
        $first = $review->reply === null;
        $review->update(['reply' => trim($text), 'replied_at' => $review->replied_at ?? now()]);

        if ($first && ($target = $this->targets->find($review->target_type, $review->target_uuid))) {
            $maker = $this->makers->summaries([$review->maker_profile_uuid])[$review->maker_profile_uuid] ?? null;
            ReviewReplied::dispatch($review->user_uuid, $target->type->value, $target->name, $target->path(), $maker->displayName ?? '');
        }

        return $review;
    }

    public function deleteReply(Review $review): Review
    {
        $review->update(['reply' => null, 'replied_at' => null]);

        return $review;
    }

    // ---------- Administration ----------

    public function forAdmin(?string $status, int $perPage = 30): LengthAwarePaginator
    {
        return Review::query()
            ->when($status === 'hidden', fn ($q) => $q->whereNotNull('hidden_at'))
            ->when($status === 'published', fn ($q) => $q->whereNull('hidden_at'))
            ->with('author:uuid,name')
            ->latest()
            ->paginate($perPage);
    }

    public function hide(Review $review, string $reason): Review
    {
        return DB::transaction(function () use ($review, $reason) {
            $review->update(['hidden_at' => now(), 'hidden_reason' => $reason]);
            $this->refreshRatings($review);

            return $review;
        });
    }

    public function restore(Review $review): Review
    {
        return DB::transaction(function () use ($review) {
            $review->update(['hidden_at' => null, 'hidden_reason' => null]);
            $this->refreshRatings($review);

            return $review;
        });
    }

    /**
     * Recalculate the target's and the Maker's rating from scratch, so they are always reproducible
     * from the reviews table (§32), and let the owning modules store them.
     */
    public function refreshRatings(Review $review): void
    {
        $target = $this->aggregate(Review::query()->where('target_type', $review->target_type)->where('target_uuid', $review->target_uuid));
        RatingChanged::dispatch($review->target_type->value, $review->target_uuid, ...$target);

        $maker = $this->aggregate(Review::query()->where('maker_profile_uuid', $review->maker_profile_uuid));
        RatingChanged::dispatch('maker', $review->maker_profile_uuid, ...$maker);
    }

    /**
     * @param  Builder<Review>  $query
     * @return array{0: float|null, 1: int}
     */
    private function aggregate($query): array
    {
        $row = $query->published()->selectRaw('coalesce(sum(rating), 0) as s, count(*) as c')->toBase()->first();

        return [Rating::average((int) $row->s, (int) $row->c), (int) $row->c];
    }

    private function isOwner(User $user, ReviewTarget $target): bool
    {
        return $this->makers->forUser($user->uuid)?->uuid === $target->makerProfileUuid;
    }
}
