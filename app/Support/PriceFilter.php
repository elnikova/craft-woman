<?php

namespace App\Support;

use App\Contracts\ExchangeRates;
use Closure;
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

    /**
     * Allowed range of an entered price bound, in whole units of the request currency (both bounds
     * inclusive, the same for price_min and price_max). The SPA mirrors these numbers.
     *
     * @var array<string, array{0: int, 1: int}>
     */
    public const LIMITS = [
        'EUR' => [1, 1000],
        'USD' => [1, 1000],
        'UAH' => [1, 50000],
    ];

    /** An entered bound: whole units with up to two decimals, no sign or exponent */
    public const AMOUNT_FORMAT = '/^\d+(\.\d{1,2})?$/D';

    /** Largest value of the price columns (unsigned integer = PostgreSQL int4); a bound above it fails the query */
    public const MAX_COLUMN_VALUE = 2147483647;

    /** @return array<string, list<mixed>> */
    public static function rules(Request $request): array
    {
        // `bail`: one message per field, the first problem in this order: not a number, bad format,
        // out of range, below "from". A badly formatted "1e5" gets only the format message.
        $bound = ['bail', 'nullable', 'numeric', self::formatRule(), ...self::boundRules($request->input('currency'))];
        // "to" may not be below "from" — checked only when both are given and "from" is well formatted
        // (a bad "from" already has its own message)
        $min = $request->input('price_min');
        $compare = $request->filled('price_min') && is_scalar($min) && preg_match(self::AMOUNT_FORMAT, (string) $min);

        return [
            'price_min' => $bound,
            'price_max' => [...$bound, ...($compare ? ['gte:price_min'] : [])],
            'currency' => ['nullable', 'required_with:price_min,price_max,convert', Rule::in(self::CURRENCIES)],
            'convert' => ['nullable', 'boolean'],
        ];
    }

    /**
     * Same format as the SPA's price field: digits with at most two decimals, "." as the point.
     * `numeric` alone would also take "1e3" or "10.555". Values that are not numbers at all are
     * left to `numeric` (one message per problem); `numeric` also makes `gte` compare numbers.
     */
    private static function formatRule(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) {
            if (is_numeric($value) && ! preg_match(self::AMOUNT_FORMAT, (string) $value)) {
                $fail('validation.price_format')->translate();
            }
        };
    }

    /**
     * Range rule for one bound: the currency's LIMITS, with a message that names the range.
     * Without a valid currency the request fails on `currency` anyway; the old wide range stays.
     *
     * @return list<mixed>
     */
    private static function boundRules(mixed $currency): array
    {
        if (! is_string($currency) || ! isset(self::LIMITS[$currency])) {
            return ['min:0', 'max:1000000'];
        }

        [$lo, $hi] = self::LIMITS[$currency];

        return [function (string $attribute, mixed $value, Closure $fail) use ($lo, $hi, $currency) {
            if (is_numeric($value) && ((float) $value < $lo || (float) $value > $hi)) {
                $fail('validation.price_range')->translate(['min' => $lo, 'max' => $hi, 'currency' => $currency]);
            }
        }];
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
            // One condition per listing currency, with the bounds converted into it (convertedBounds).
            $query->where(function ($q) use ($query, $rates, $currency, $column, $min, $max) {
                $groups = 0;
                foreach ($rates as $listing => $uahPerUnit) {
                    $bounds = self::convertedBounds($min, $max, $rates[$currency] / $uahPerUnit);
                    if ($bounds === null) {
                        continue; // no listing in this currency can be that expensive
                    }
                    $groups++;
                    $q->orWhere(fn ($w) => $w->where($query->qualifyColumn('currency'), $listing)
                        ->when($bounds['min'] !== null, fn ($w) => $w->where($query->qualifyColumn($column), '>=', $bounds['min']))
                        ->when($bounds['max'] !== null, fn ($w) => $w->where($query->qualifyColumn($column), '<=', $bounds['max'])));
                }
                if ($groups === 0) {
                    $q->whereRaw('1 = 0'); // an empty group would match everything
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

    /**
     * Bounds in minor units converted into one listing currency, kept within the price column.
     * Rounding outwards keeps a listing that converts to exactly a bound inside the range.
     * A max above the column limit is dropped (every listing is below it); a min above it means
     * nothing in that currency can match, returned as null.
     *
     * @return array{min: int|null, max: int|null}|null
     */
    public static function convertedBounds(?float $min, ?float $max, float $factor): ?array
    {
        $lo = $min !== null ? floor($min * $factor) : null;
        $hi = $max !== null ? ceil($max * $factor) : null;

        if ($lo !== null && $lo > self::MAX_COLUMN_VALUE) {
            return null;
        }

        return [
            'min' => $lo !== null ? (int) $lo : null,
            'max' => $hi !== null && $hi <= self::MAX_COLUMN_VALUE ? (int) $hi : null,
        ];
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
