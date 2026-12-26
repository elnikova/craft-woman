<?php

namespace Modules\Community\Infrastructure\Persistence;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * A Maker's community post (domain-rules.md §33).
 *
 * @property string $uuid
 * @property string $maker_profile_uuid
 * @property string $body
 * @property string|null $link_url
 * @property string|null $product_uuid
 * @property int $likes_count
 * @property int $comments_count
 * @property Carbon|null $edited_at
 * @property Carbon|null $hidden_at
 * @property string|null $hidden_reason
 */
class Post extends Model
{
    use HasUuids;

    protected $primaryKey = 'uuid';

    /** @var array<string, mixed> counters start at zero before the row is re-read */
    protected $attributes = ['likes_count' => 0, 'comments_count' => 0];

    protected $fillable = ['maker_profile_uuid', 'body', 'link_url', 'product_uuid', 'edited_at', 'hidden_at', 'hidden_reason'];

    protected function casts(): array
    {
        return [
            'likes_count' => 'integer',
            'comments_count' => 'integer',
            'edited_at' => 'datetime',
            'hidden_at' => 'datetime',
        ];
    }

    /** @return HasMany<PostImage, $this> */
    public function images(): HasMany
    {
        return $this->hasMany(PostImage::class, 'post_uuid')->orderBy('sort_order');
    }

    /** @return HasMany<PostComment, $this> */
    public function comments(): HasMany
    {
        return $this->hasMany(PostComment::class, 'post_uuid');
    }

    /** @return HasMany<PostLike, $this> */
    public function likes(): HasMany
    {
        return $this->hasMany(PostLike::class, 'post_uuid');
    }

    /** @param Builder<Post> $query */
    public function scopeVisible(Builder $query): void
    {
        $query->whereNull('hidden_at');
    }

    public function isHidden(): bool
    {
        return $this->hidden_at !== null;
    }
}
