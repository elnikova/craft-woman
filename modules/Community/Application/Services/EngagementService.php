<?php

namespace Modules\Community\Application\Services;

use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Modules\Community\Application\Events\PostCommented;
use Modules\Community\Domain\Exceptions\CommunityRuleViolation;
use Modules\Community\Infrastructure\Persistence\Post;
use Modules\Community\Infrastructure\Persistence\PostComment;
use Modules\Community\Infrastructure\Persistence\PostLike;
use Modules\Identity\Application\Contracts\MakerDirectory;

/**
 * Likes and comments. Liking is idempotent (§35): the counters are recounted from the rows,
 * so a double click or a retried request can never inflate them.
 */
final class EngagementService
{
    public function __construct(private readonly MakerDirectory $makers) {}

    public function like(Post $post, User $user): Post
    {
        $this->assertOpen($post);
        PostLike::query()->insertOrIgnore(['post_uuid' => $post->uuid, 'user_uuid' => $user->uuid, 'created_at' => now()]);

        return $this->recountLikes($post);
    }

    public function unlike(Post $post, User $user): Post
    {
        PostLike::query()->where('post_uuid', $post->uuid)->where('user_uuid', $user->uuid)->delete();

        return $this->recountLikes($post);
    }

    /**
     * @param  list<string>  $postUuids
     * @return array<string, true> posts the user has liked
     */
    public function likedBy(?User $user, array $postUuids): array
    {
        if (! $user || $postUuids === []) {
            return [];
        }

        return PostLike::query()->where('user_uuid', $user->uuid)->whereIn('post_uuid', $postUuids)
            ->pluck('post_uuid')->mapWithKeys(fn ($uuid) => [$uuid => true])->all();
    }

    /** Oldest first, so a conversation reads top to bottom */
    public function comments(Post $post, int $perPage = 50): LengthAwarePaginator
    {
        return $post->comments()->visible()->with('author:uuid,name')->oldest()->paginate($perPage);
    }

    public function comment(Post $post, User $user, string $body): PostComment
    {
        $this->assertOpen($post);

        $comment = DB::transaction(function () use ($post, $user, $body) {
            $comment = $post->comments()->create(['user_uuid' => $user->uuid, 'body' => trim($body)]);
            $this->recountComments($post);

            return $comment;
        });

        $owner = $this->makers->summaries([$post->maker_profile_uuid])[$post->maker_profile_uuid] ?? null;
        if ($owner && $owner->userUuid !== $user->uuid) {
            PostCommented::dispatch($post->uuid, $user->name, PostService::excerpt($comment->body), [$owner->userUuid]);
        }

        return $comment->load('author:uuid,name');
    }

    /** The comment's author and the post's Maker may delete it */
    public function canDelete(PostComment $comment, User $user): bool
    {
        return $comment->user_uuid === $user->uuid
            || $this->makers->forUser($user->uuid)?->uuid === $comment->post->maker_profile_uuid;
    }

    public function deleteComment(PostComment $comment): void
    {
        DB::transaction(function () use ($comment) {
            $comment->delete();
            $this->recountComments($comment->post);
        });
    }

    public function commentsForAdmin(?string $status, int $perPage = 30): LengthAwarePaginator
    {
        return PostComment::query()
            ->when($status === 'hidden', fn ($q) => $q->whereNotNull('hidden_at'))
            ->when($status === 'visible', fn ($q) => $q->whereNull('hidden_at'))
            ->with('author:uuid,name')->latest()->paginate($perPage);
    }

    public function hideComment(PostComment $comment, string $reason): PostComment
    {
        return DB::transaction(function () use ($comment, $reason) {
            $comment->update(['hidden_at' => now(), 'hidden_reason' => $reason]);
            $this->recountComments($comment->post);

            return $comment;
        });
    }

    public function restoreComment(PostComment $comment): PostComment
    {
        return DB::transaction(function () use ($comment) {
            $comment->update(['hidden_at' => null, 'hidden_reason' => null]);
            $this->recountComments($comment->post);

            return $comment;
        });
    }

    private function assertOpen(Post $post): void
    {
        if ($post->isHidden()) {
            throw CommunityRuleViolation::hidden();
        }
    }

    private function recountLikes(Post $post): Post
    {
        $post->likes_count = $post->likes()->count();
        $post->saveQuietly();

        return $post;
    }

    private function recountComments(Post $post): void
    {
        $post->comments_count = $post->comments()->visible()->count();
        $post->saveQuietly();
    }
}
