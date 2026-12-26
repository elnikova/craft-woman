<?php

namespace Modules\Community\Infrastructure\Persistence;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property string $uuid
 * @property string $post_uuid
 * @property string $user_uuid
 * @property string $body
 * @property Carbon|null $hidden_at
 * @property string|null $hidden_reason
 */
class PostComment extends Model
{
    use HasUuids;

    protected $primaryKey = 'uuid';

    protected $fillable = ['post_uuid', 'user_uuid', 'body', 'hidden_at', 'hidden_reason'];

    protected function casts(): array
    {
        return ['hidden_at' => 'datetime'];
    }

    /** @return BelongsTo<Post, $this> */
    public function post(): BelongsTo
    {
        return $this->belongsTo(Post::class, 'post_uuid');
    }

    /** @return BelongsTo<User, $this> */
    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_uuid');
    }

    /** @param Builder<PostComment> $query */
    public function scopeVisible(Builder $query): void
    {
        $query->whereNull('hidden_at');
    }
}
