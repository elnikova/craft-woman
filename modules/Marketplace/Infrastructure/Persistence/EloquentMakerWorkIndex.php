<?php

namespace Modules\Marketplace\Infrastructure\Persistence;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Modules\Identity\Application\Contracts\MakerWorkIndex;
use Modules\Marketplace\Domain\ProductStatus;

class EloquentMakerWorkIndex implements MakerWorkIndex
{
    public function makerUuidsMatching(string $term): Builder
    {
        $like = "%{$term}%";
        $tagged = DB::table('product_tags')
            ->join('tags', 'tags.uuid', '=', 'product_tags.tag_uuid')
            ->whereLike('tags.name', $like)
            ->select('product_tags.product_uuid');
        // Category names may be translated; the JSON is searched as text
        $categorized = DB::table('categorizables')
            ->join('categories', 'categories.uuid', '=', 'categorizables.category_uuid')
            ->where('categorizables.categorizable_type', (new Product)->getMorphClass())
            ->where('categories.is_visible', true)
            ->where(fn ($q) => $q->whereLike('categories.name', $like)->orWhereLike('categories.translations', $like))
            ->select('categorizables.categorizable_uuid');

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

    public function crafts(array $makerUuids): array
    {
        if ($makerUuids === []) {
            return [];
        }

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
