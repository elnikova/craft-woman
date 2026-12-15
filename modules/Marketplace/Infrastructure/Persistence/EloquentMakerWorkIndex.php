<?php

namespace Modules\Marketplace\Infrastructure\Persistence;

use App\Support\Search;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Modules\Identity\Application\Contracts\MakerWorkIndex;
use Modules\Marketplace\Domain\ProductStatus;

class EloquentMakerWorkIndex implements MakerWorkIndex
{
    public function makerUuidsMatching(string $term): Builder
    {
        $tagged = DB::table('product_tags')
            ->join('tags', 'tags.uuid', '=', 'product_tags.tag_uuid')
            ->select('product_tags.product_uuid');
        Search::where($tagged, ['tags.name'], $term);
        // Category names in every language
        $categorized = DB::table('categorizables')
            ->join('categories', 'categories.uuid', '=', 'categorizables.category_uuid')
            ->where('categorizables.categorizable_type', (new Product)->getMorphClass())
            ->where('categories.is_visible', true)
            ->select('categorizables.categorizable_uuid');
        Search::where($categorized, ['categories.name', ...Search::translations(['name'], table: 'categories')], $term);

        return $this->publishedProducts()
            ->where(fn ($q) => $q->whereIn('uuid', $tagged)->orWhereIn('uuid', $categorized))
            ->select('maker_profile_uuid');
    }

    public function makerUuidsInCategory(string $slug): Builder
    {
        $uuids = Category::query()->visible()->where('slug', $slug)->first()?->selfAndDescendantUuids() ?? [];

        return $this->publishedProducts()
            ->whereIn('uuid', DB::table('categorizables')
                ->where('categorizable_type', (new Product)->getMorphClass())
                ->whereIn('category_uuid', $uuids)
                ->select('categorizable_uuid'))
            ->select('maker_profile_uuid');
    }

    public function crafts(Builder $makerUuids): array
    {
        $pairs = $this->publishedProducts()
            ->join('categorizables', fn ($j) => $j->on('categorizables.categorizable_uuid', '=', 'products.uuid')
                ->where('categorizables.categorizable_type', (new Product)->getMorphClass()))
            ->whereIn('products.maker_profile_uuid', $makerUuids)
            ->distinct()
            ->get(['products.maker_profile_uuid as maker', 'categorizables.category_uuid as category']);

        $categories = Category::query()->visible()->get()->keyBy('uuid');
        $root = function (string $uuid) use ($categories): ?Category {
            $category = $categories->get($uuid);
            while ($category?->parent_uuid !== null) {
                $category = $categories->get($category->parent_uuid);
            }

            return $category;
        };

        // A Maker counts once per craft, however many products they have in it
        $makers = [];
        foreach ($pairs as $pair) {
            if ($top = $root($pair->category)) {
                $makers[$top->uuid][$pair->maker] = true;
            }
        }

        $crafts = [];
        foreach ($makers as $uuid => $set) {
            $category = $categories->get($uuid);
            $crafts[] = ['slug' => $category->slug, 'name' => (string) $category->translate('name'), 'count' => count($set)];
        }
        usort($crafts, fn ($a, $b) => [$b['count'], $a['name']] <=> [$a['count'], $b['name']]);

        return $crafts;
    }

    private function publishedProducts(): Builder
    {
        return DB::table('products')
            ->where('products.status', ProductStatus::Published->value)
            ->whereNull('products.deleted_at');
    }
}
