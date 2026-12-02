<?php

namespace App\Support;

use Illuminate\Contracts\Database\Query\Builder as QueryBuilder;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Price range filter shared by the product, course and workshop catalogs.
 *
 * Prices in different currencies can't be compared (there is no conversion), so a range always
 * belongs to one currency: `?currency=EUR&price_min=10&price_max=40` (whole units, inclusive).
 * Listings in other currencies are left out while a range is set. The base price is used,
 * the same one the catalogs sort by.
 */
final class PriceFilter
{
    /** Same list as Marketplace\Domain\Currency; kept here so every catalog can use it */
    public const CURRENCIES = ['EUR', 'USD', 'UAH'];

    /** All three currencies have two decimals */
    private const MINOR = 100;

    /** @return array<string, list<mixed>> */
    public static function rules(Request $request): array
    {
        return [
            'price_min' => ['nullable', 'numeric', 'min:0', 'max:1000000'],
            // "to" may not be below "from" — checked only when both are given
            'price_max' => ['nullable', 'numeric', 'min:0', 'max:1000000', ...($request->filled('price_min') ? ['gte:price_min'] : [])],
            'currency' => ['nullable', 'required_with:price_min,price_max', Rule::in(self::CURRENCIES)],
        ];
    }

    /** @param  Builder<\Illuminate\Database\Eloquent\Model>  $query */
    public static function apply(Builder $query, Request $request, string $column = 'price_amount_minor'): void
    {
        $min = $request->input('price_min');
        $max = $request->input('price_max');
        $currency = $request->string('currency')->toString();

        if ($currency !== '') {
            $query->where($query->qualifyColumn('currency'), $currency);
        }
        if ($min !== null && $min !== '') {
            $query->where($query->qualifyColumn($column), '>=', (int) round((float) $min * self::MINOR));
        }
        if ($max !== null && $max !== '') {
            $query->where($query->qualifyColumn($column), '<=', (int) round((float) $max * self::MINOR));
        }
    }

    /**
     * Price bounds per currency for the listings a catalog would show without a price filter,
     * most common currency first. The SPA uses them to pick a default currency and placeholders.
     *
     * @param  Builder<\Illuminate\Database\Eloquent\Model>|QueryBuilder  $query
     * @return list<array{currency: string, count: int, min_amount_minor: int, max_amount_minor: int}>
     */
    public static function ranges(Builder|QueryBuilder $query, string $column = 'price_amount_minor'): array
    {
        $base = $query instanceof Builder ? $query->toBase() : $query;
        $table = $base->from;

        return $base->cloneWithout(['orders', 'columns', 'limit', 'offset'])
            ->cloneWithoutBindings(['order', 'select'])
            ->selectRaw("{$table}.currency as currency, count(*) as n, min({$table}.{$column}) as lo, max({$table}.{$column}) as hi")
            ->groupBy("{$table}.currency")
            ->orderByDesc('n')
            ->orderBy("{$table}.currency")
            ->get()
            ->map(fn ($r) => [
                'currency' => (string) $r->currency,
                'count' => (int) $r->n,
                'min_amount_minor' => (int) $r->lo,
                'max_amount_minor' => (int) $r->hi,
            ])
            ->all();
    }
}
