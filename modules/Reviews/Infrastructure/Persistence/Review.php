<?php

namespace Modules\Reviews\Infrastructure\Persistence;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Modules\Reviews\Domain\ReviewTargetType;

/**
 * @property string $uuid
 * @property string $user_uuid
 * @property ReviewTargetType $target_type
 * @property string $target_uuid
 * @property string $maker_profile_uuid
 * @property int $rating
 * @property string|null $body
 * @property Carbon|null $edited_at
 * @property string|null $reply
 * @property Carbon|null $replied_at
 * @property Carbon|null $hidden_at
 * @property string|null $hidden_reason
 */
class Review extends Model
{
    use HasUuids;

    protected $primaryKey = 'uuid';

    protected $fillable = [
        'user_uuid', 'target_type', 'target_uuid', 'maker_profile_uuid', 'rating', 'body', 'edited_at',
        'reply', 'replied_at', 'hidden_at', 'hidden_reason',
    ];

    protected function casts(): array
    {
        return [
            'target_type' => ReviewTargetType::class,
            'rating' => 'integer',
            'edited_at' => 'datetime',
            'replied_at' => 'datetime',
            'hidden_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_uuid');
    }

    /** @param Builder<Review> $query */
    public function scopePublished(Builder $query): void
    {
        $query->whereNull('hidden_at');
    }

    public function isHidden(): bool
    {
        return $this->hidden_at !== null;
    }
}
