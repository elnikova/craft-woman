<?php

namespace Modules\Marketplace\Infrastructure\Persistence;

use App\Support\HasTranslations;
use Database\Factories\ProductFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphToMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Modules\Marketplace\Domain\Currency;
use Modules\Marketplace\Domain\ProductStatus;
use Modules\Marketplace\Domain\ProductType;
use Modules\Marketplace\Domain\ValueObjects\Money;

/**
 * @property string $uuid
 * @property string $maker_profile_uuid
 * @property ProductType $type
 * @property ProductStatus $status
 * @property Currency $currency
 * @property int $price_amount_minor
 */
class Product extends Model
{
    /** @use HasFactory<ProductFactory> */
    use HasFactory, HasTranslations, HasUuids, SoftDeletes;

    /** @var list<string> */
    protected array $translatable = ['name', 'description', 'shipping_info'];

    /** categorizable_type value (schema §4.6) */
    public const MORPH = 'product';

    protected $primaryKey = 'uuid';

    protected $fillable = [
        'maker_profile_uuid', 'type', 'name', 'slug', 'description',
        'price_amount_minor', 'currency', 'production_time_days', 'shipping_info', 'content_locale',
    ];

    protected $attributes = ['status' => 'draft', 'currency' => 'EUR', 'price_amount_minor' => 0];

    protected function casts(): array
    {
        return [
            'rating_avg' => 'float',
            'rating_count' => 'integer',
            'type' => ProductType::class,
            'status' => ProductStatus::class,
            'currency' => Currency::class,
            'price_amount_minor' => 'integer',
            'production_time_days' => 'integer',
            'published_at' => 'datetime',
        ];
    }

    protected static function newFactory(): ProductFactory
    {
        return ProductFactory::new();
    }

    public function price(): Money
    {
        return new Money($this->price_amount_minor, $this->currency);
    }

    /** @return HasMany<ProductVariant, $this> */
    public function variants(): HasMany
    {
        return $this->hasMany(ProductVariant::class, 'product_uuid')->orderByDesc('is_default')->orderBy('created_at');
    }

    /** @return HasMany<ProductImage, $this> */
    public function images(): HasMany
    {
        return $this->hasMany(ProductImage::class, 'product_uuid')->orderBy('sort_order');
    }

    /** @return HasMany<ProductFile, $this> */
    public function files(): HasMany
    {
        return $this->hasMany(ProductFile::class, 'product_uuid')->orderBy('sort_order');
    }

    /** @return BelongsToMany<Tag, $this> */
    public function tags(): BelongsToMany
    {
        return $this->belongsToMany(Tag::class, 'product_tags', 'product_uuid', 'tag_uuid');
    }

    /** @return MorphToMany<Category, $this> */
    public function categories(): MorphToMany
    {
        return $this->morphToMany(Category::class, 'categorizable', 'categorizables', 'categorizable_uuid', 'category_uuid')
            ->withPivot('created_at');
    }

    /** @param Builder<self> $query */
    public function scopePublished(Builder $query): void
    {
        $query->where($query->qualifyColumn('status'), ProductStatus::Published);
    }
}
