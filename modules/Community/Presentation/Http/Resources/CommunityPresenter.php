<?php

namespace Modules\Community\Presentation\Http\Resources;

use App\Models\User;
use App\Support\ImageSanitizer;
use Modules\Community\Application\Services\EngagementService;
use Modules\Community\Application\Services\PostService;
use Modules\Community\Infrastructure\Persistence\Post;
use Modules\Community\Infrastructure\Persistence\PostComment;
use Modules\Community\Infrastructure\Persistence\PostImage;
use Modules\Identity\Application\Contracts\MakerDirectory;
use Modules\Identity\Application\Contracts\MakerSummary;
use Modules\Marketplace\Application\Contracts\ProductCatalog;

/** JSON for posts and comments; lists load Makers, products and likes in one query each. */
final class CommunityPresenter
{
    public function __construct(
        private readonly MakerDirectory $makers,
        private readonly ProductCatalog $products,
        private readonly EngagementService $engagement,
    ) {}

    /**
     * @param  iterable<Post>  $posts
     * @return list<array<string, mixed>>
     */
    public function posts(iterable $posts, ?User $viewer, bool $moderation = false): array
    {
        $posts = collect($posts);
        $makers = $this->makers->summaries($posts->pluck('maker_profile_uuid')->unique()->values()->all());
        $productUuids = $posts->pluck('product_uuid')->filter()->unique()->values();
        $products = $productUuids->isEmpty() ? [] : collect($this->products->lines($productUuids->map(fn ($u) => [$u, null])->all()))->keyBy('productUuid')->all();
        $liked = $this->engagement->likedBy($viewer, $posts->pluck('uuid')->all());
        $mine = $viewer ? $this->makers->forUser($viewer->uuid)?->uuid : null;

        return $posts->map(function (Post $p) use ($makers, $products, $liked, $mine, $moderation) {
            $maker = $makers[$p->maker_profile_uuid] ?? null;
            $product = $p->product_uuid ? ($products[$p->product_uuid] ?? null) : null;
            $isMine = $mine !== null && $mine === $p->maker_profile_uuid;

            return [
                'uuid' => $p->uuid,
                'body' => $p->body,
                'link_url' => $p->link_url,
                'images' => $p->images->map(fn (PostImage $i) => ['uuid' => $i->uuid, 'url' => $i->file_url, 'thumb_url' => ImageSanitizer::thumbnailUrl(PostService::IMAGE_DISK, $i->storage_path)])->values(),
                'product' => $product && $product->isPurchasable ? [
                    'uuid' => $product->productUuid,
                    'name' => $product->productName,
                    'slug' => $product->slug,
                    'image_url' => $product->imageUrl,
                    'price_amount_minor' => $product->unitPriceMinor,
                    'currency' => $product->currency,
                ] : null,
                // The editor needs the reference even when the product is off sale
                'product_uuid' => $isMine ? $p->product_uuid : null,
                'maker' => $maker ? $this->maker($maker) : null,
                'likes_count' => $p->likes_count,
                'comments_count' => $p->comments_count,
                'liked' => isset($liked[$p->uuid]),
                'is_mine' => $isMine,
                'created_at' => $p->created_at?->toIso8601String(),
                'edited_at' => $p->edited_at?->toIso8601String(),
                'hidden' => ($isMine || $moderation) && $p->hidden_at ? ['at' => $p->hidden_at->toIso8601String(), 'reason' => $p->hidden_reason] : null,
            ];
        })->values()->all();
    }

    /** @return array<string, mixed> */
    public function post(Post $post, ?User $viewer, bool $moderation = false): array
    {
        return $this->posts([$post], $viewer, $moderation)[0];
    }

    /**
     * @param  iterable<PostComment>  $comments
     * @return list<array<string, mixed>>
     */
    public function comments(iterable $comments, ?User $viewer, bool $moderation = false): array
    {
        $comments = collect($comments);
        $posts = Post::query()->whereIn('uuid', $comments->pluck('post_uuid')->unique())->get(['uuid', 'maker_profile_uuid', 'body'])->keyBy('uuid');
        $makers = $this->makers->summaries($posts->pluck('maker_profile_uuid')->unique()->values()->all());
        $viewerMaker = $viewer ? $this->makers->forUser($viewer->uuid)?->uuid : null;

        return $comments->map(function (PostComment $c) use ($posts, $makers, $viewer, $viewerMaker, $moderation) {
            $post = $posts->get($c->post_uuid);
            $postMaker = $post ? ($makers[$post->maker_profile_uuid] ?? null) : null;
            $byPostAuthor = $postMaker?->userUuid === $c->user_uuid;

            return [
                'uuid' => $c->uuid,
                'body' => $c->body,
                'author' => [
                    'name' => $byPostAuthor ? $postMaker->displayName : ($c->author->name ?? '—'),
                    'is_post_author' => $byPostAuthor,
                ],
                'created_at' => $c->created_at?->toIso8601String(),
                'can_delete' => $viewer !== null && ($c->user_uuid === $viewer->uuid || ($viewerMaker !== null && $viewerMaker === $post?->maker_profile_uuid)),
                'hidden' => $moderation && $c->hidden_at ? ['at' => $c->hidden_at->toIso8601String(), 'reason' => $c->hidden_reason] : null,
                'post' => $moderation && $post ? ['uuid' => $post->uuid, 'excerpt' => PostService::excerpt($post->body, 120)] : null,
            ];
        })->values()->all();
    }

    /** @return array<string, mixed> */
    public function maker(MakerSummary $m): array
    {
        return ['uuid' => $m->uuid, 'display_name' => $m->displayName, 'slug' => $m->slug, 'avatar_url' => $m->avatarUrl, 'city' => $m->city];
    }
}
