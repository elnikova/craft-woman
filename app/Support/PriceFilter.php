<?php

namespace App\Support;

use App\Contracts\ExchangeRates;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Price range filter shared by the product, course and workshop catalogs.
 *
 * Two ways to read a range (whole units, inclusive; the base price, the one catalogs sort by):
 *
 * - `?currency=EUR&price_min=10&price_max=40`: listings priced in euros only.
 * - `…&convert=1`: approximately, in the visitor's currency: the bounds are converted into every
 *   listing currency at the official rates (App\Contracts\ExchangeRates), so a hryvnia range
 *   also finds listings priced in euros and dollars. Without rates it falls back to the first way.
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
            'currency' => ['nullable', 'required_with:price_min,price_max,convert', Rule::in(self::CURRENCIES)],
            'convert' => ['nullable', 'boolean'],
        ];
    }

    /**
     * @template TModel of \Illuminate\Database\Eloquent\Model
     *
     * @param  Builder<TModel>  $query
     */
    public static function apply(Builder $query, Request $request, string $column = 'price_amount_minor'): void
    {
        $min = $request->input('price_min');
        $max = $request->input('price_max');
        $currency = $request->string('currency')->toString();

        $min = $min !== null && $min !== '' ? (float) $min * self::MINOR : null;
        $max = $max !== null && $max !== '' ? (float) $max * self::MINOR : null;
        $rates = $currency !== '' && $request->boolean('convert') ? self::rates() : null;

        if ($rates !== null && isset($rates[$currency])) {
            // One condition per listing currency, with the bounds converted into it. Rounding outwards keeps
            // a listing that converts to exactly a bound inside the range.
            $query->where(function ($q) use ($query, $rates, $currency, $column, $min, $max) {
                foreach ($rates as $listing => $uahPerUnit) {
                    $factor = $rates[$currency] / $uahPerUnit;
                    $q->orWhere(fn ($w) => $w->where($query->qualifyColumn('currency'), $listing)
                        ->when($min !== null, fn ($w) => $w->where($query->qualifyColumn($column), '>=', (int) floor($min * $factor)))
                        ->when($max !== null, fn ($w) => $w->where($query->qualifyColumn($column), '<=', (int) ceil($max * $factor))));
                }
            });

            return;
        }

        if ($currency !== '') {
            $query->where($query->qualifyColumn('currency'), $currency);
        }
        if ($min !== null) {
            $query->where($query->qualifyColumn($column), '>=', (int) round($min));
        }
        if ($max !== null) {
            $query->where($query->qualifyColumn($column), '<=', (int) round($max));
        }
    }

    /** @return array<string, float>|null hryvnias per unit, only for currencies the catalogs use */
    private static function rates(): ?array
    {
        $rates = app()->bound(ExchangeRates::class) ? app(ExchangeRates::class)->uahPerUnit() : null;
        $rates = array_filter(array_intersect_key($rates ?? [], array_flip(self::CURRENCIES)), fn ($r) => $r > 0);

        return count($rates) === count(self::CURRENCIES) ? $rates : null;
    }

    /**
     * Price bounds per currency for the listings a catalog would show without a price filter,
     * most common currency first. The SPA uses them to pick a default currency and placeholders.
     *
     * @template TModel of \Illuminate\Database\Eloquent\Model
     *
     * @param  Builder<TModel>|QueryBuilder  $query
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
