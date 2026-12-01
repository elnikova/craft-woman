<?php

namespace Modules\Reviews\Presentation\Http\Resources;

use App\Models\User;
use Illuminate\Support\Collection;
use Modules\Reviews\Application\Contracts\ReviewTarget;
use Modules\Reviews\Application\Contracts\ReviewTargets;
use Modules\Reviews\Infrastructure\Persistence\Review;

/** JSON for reviews; list endpoints load their targets in one go. */
final class ReviewPresenter
{
    public function __construct(private readonly ReviewTargets $targets) {}

    /** @return array<string, mixed> */
    public function review(Review $r, ?User $viewer = null, ?ReviewTarget $target = null, bool $moderation = false): array
    {
        $isMine = $viewer?->uuid === $r->user_uuid;

        return [
            'uuid' => $r->uuid,
            'rating' => $r->rating,
            'body' => $r->body,
            'author' => ['name' => $r->author?->name ?? '—'],
            'created_at' => $r->created_at?->toIso8601String(),
            'edited_at' => $r->edited_at?->toIso8601String(),
            'reply' => $r->reply,
            'replied_at' => $r->replied_at?->toIso8601String(),
            'is_mine' => $isMine,
            // The author and moderators see why a review was hidden
            'hidden' => $isMine || $moderation ? ($r->hidden_at ? ['at' => $r->hidden_at->toIso8601String(), 'reason' => $r->hidden_reason] : null) : null,
            'target' => $target ? $this->target($target) : null,
        ];
    }

    /**
     * @param  iterable<Review>  $reviews
     * @return Collection<int, array<string, mixed>>
     */
    public function withTargets(iterable $reviews, ?User $viewer = null, bool $moderation = false): Collection
    {
        $reviews = collect($reviews);
        $targets = $this->targets->many($reviews->map(fn (Review $r) => [$r->target_type, $r->target_uuid])->all());

        return $reviews->map(fn (Review $r) => $this->review($r, $viewer, $targets["{$r->target_type->value}:{$r->target_uuid}"] ?? null, $moderation))->values();
    }

    /** @return array<string, mixed> */
    public function target(ReviewTarget $t): array
    {
        return ['type' => $t->type->value, 'uuid' => $t->uuid, 'name' => $t->name, 'slug' => $t->slug, 'image_url' => $t->imageUrl];
    }
}
