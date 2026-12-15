<?php

namespace Modules\Community\Application\Services;

use App\Models\User;
use App\Support\ImageSanitizer;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Modules\Community\Application\Events\PostPublished;
use Modules\Community\Domain\Exceptions\CommunityRuleViolation;
use Modules\Community\Infrastructure\Persistence\MakerFollow;
use Modules\Community\Infrastructure\Persistence\Post;
use Modules\Community\Infrastructure\Persistence\PostImage;
use Modules\Identity\Application\Contracts\MakerDirectory;
use Modules\Identity\Application\Contracts\MakerSummary;
use Modules\Marketplace\Application\Contracts\ProductCatalog;

/**
 * Maker posts (domain-rules.md §33, §35): published at once, without review; administrators hide
 * posts that break the rules. Posts of suspended Makers disappear from every feed.
 */
final class PostService
{
    public const IMAGE_DISK = 'public';

    public const MAX_IMAGES = 6;

    public function __construct(
        private readonly MakerDirectory $makers,
        private readonly ProductCatalog $products,
    ) {}

    /** The approved Maker behind a user, or a rule violation */
    public function makerOf(User $user): MakerSummary
    {
        $maker = $this->makers->forUser($user->uuid);
        if (! $maker?->isApproved) {
            throw CommunityRuleViolation::makerNotApproved();
        }

        return $maker;
    }

    /**
     * Visible posts, newest first: everyone's, only followed Makers', or one Maker's.
     */
    public function feed(?User $viewer, bool $followingOnly = false, ?string $makerUuid = null, int $perPage = 10): LengthAwarePaginator
    {
        return Post::query()->visible()
            ->whereIn('maker_profile_uuid', $this->makers->approvedMakerUuidsQuery())
            ->when($makerUuid, fn ($q) => $q->where('maker_profile_uuid', $makerUuid))
            ->when($followingOnly, fn ($q) => $q->whereIn(
                'maker_profile_uuid',
                MakerFollow::query()->select('maker_profile_uuid')->where('user_uuid', $viewer?->uuid),
            ))
            ->with('images')
            ->latest()
            ->paginate($perPage);
    }

    /** A post the public may open; hidden ones only for their author and moderators */
    public function isVisibleTo(Post $post, ?User $viewer): bool
    {
        if ($viewer?->isAdmin() || $this->isOwner($post, $viewer)) {
            return true;
        }

        return ! $post->isHidden() && ($this->makers->summaries([$post->maker_profile_uuid])[$post->maker_profile_uuid]->isApproved ?? false);
    }

    public function isOwner(Post $post, ?User $user): bool
    {
        return $user !== null && $this->makers->forUser($user->uuid)?->uuid === $post->maker_profile_uuid;
    }

    /** The Maker's own posts, hidden ones included */
    public function forMaker(string $makerUuid, int $perPage = 20): LengthAwarePaginator
    {
        return Post::query()->where('maker_profile_uuid', $makerUuid)->with('images')->latest()->paginate($perPage);
    }

    /**
     * @param  array{body: string, link_url?: string|null, product_uuid?: string|null}  $data
     * @param  list<UploadedFile>  $images
     */
    public function create(MakerSummary $maker, array $data, array $images = []): Post
    {
        $this->assertOwnProduct($maker, $data['product_uuid'] ?? null);
        if (count($images) > self::MAX_IMAGES) {
            throw CommunityRuleViolation::tooManyImages(self::MAX_IMAGES);
        }

        $post = DB::transaction(function () use ($maker, $data, $images) {
            $post = Post::create([
                'maker_profile_uuid' => $maker->uuid,
                'body' => trim($data['body']),
                'link_url' => $data['link_url'] ?? null,
                'product_uuid' => $data['product_uuid'] ?? null,
            ]);
            foreach ($images as $file) {
                $this->storeImage($post, $file);
            }

            return $post;
        });

        $followers = MakerFollow::query()->where('maker_profile_uuid', $maker->uuid)->pluck('user_uuid')->all();
        if ($followers !== []) {
            PostPublished::dispatch($post->uuid, $maker->displayName, self::excerpt($post->body), $followers);
        }

        return $post->load('images');
    }

    /** @param  array{body?: string, link_url?: string|null, product_uuid?: string|null}  $data */
    public function update(Post $post, MakerSummary $maker, array $data): Post
    {
        if (array_key_exists('product_uuid', $data)) {
            $this->assertOwnProduct($maker, $data['product_uuid']);
        }
        if (isset($data['body'])) {
            $data['body'] = trim($data['body']);
        }
        $post->fill($data);
        if ($post->isDirty(['body', 'link_url', 'product_uuid'])) {
            $post->edited_at = now();
        }
        $post->save();

        return $post->load('images');
    }

    public function delete(Post $post): void
    {
        DB::transaction(function () use ($post) {
            $paths = $post->images()->pluck('storage_path')->all();
            $post->delete();
            DB::afterCommit(fn () => ImageSanitizer::delete(self::IMAGE_DISK, $paths));
        });
    }

    public function addImage(Post $post, UploadedFile $file): Post
    {
        if ($post->images()->count() >= self::MAX_IMAGES) {
            throw CommunityRuleViolation::tooManyImages(self::MAX_IMAGES);
        }
        $this->storeImage($post, $file);

        return $post->load('images');
    }

    public function deleteImage(Post $post, PostImage $image): Post
    {
        abort_unless($image->post_uuid === $post->uuid, 404);
        ImageSanitizer::delete(self::IMAGE_DISK, $image->storage_path);
        $image->delete();

        return $post->load('images');
    }

    // ---------- Moderation ----------

    public function forAdmin(?string $status, int $perPage = 30): LengthAwarePaginator
    {
        return Post::query()
            ->when($status === 'hidden', fn ($q) => $q->whereNotNull('hidden_at'))
            ->when($status === 'visible', fn ($q) => $q->whereNull('hidden_at'))
            ->with('images')->latest()->paginate($perPage);
    }

    public function hide(Post $post, string $reason): Post
    {
        $post->update(['hidden_at' => now(), 'hidden_reason' => $reason]);

        return $post->load('images');
    }

    public function restore(Post $post): Post
    {
        $post->update(['hidden_at' => null, 'hidden_reason' => null]);

        return $post->load('images');
    }

    /** A short single-line quote for notifications */
    public static function excerpt(string $text, int $limit = 80): string
    {
        return Str::limit(trim((string) preg_replace('/\s+/u', ' ', $text)), $limit);
    }

    private function storeImage(Post $post, UploadedFile $file): void
    {
        $path = ImageSanitizer::store($file, "posts/{$post->uuid}", self::IMAGE_DISK);
        $post->images()->create([
            'storage_path' => $path,
            'file_url' => Storage::disk(self::IMAGE_DISK)->url($path),
            'sort_order' => (int) $post->images()->max('sort_order') + 1,
        ]);
    }

    private function assertOwnProduct(MakerSummary $maker, ?string $productUuid): void
    {
        if ($productUuid !== null && $this->products->line($productUuid)?->makerUuid !== $maker->uuid) {
            throw CommunityRuleViolation::notYourProduct();
        }
    }
}
