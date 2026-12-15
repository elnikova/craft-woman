<?php

namespace App\Support;

use Illuminate\Contracts\Database\Query\Builder as BuilderContract;
use Illuminate\Database\Connection;
use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Database\Query\Builder;

/**
 * Case-insensitive text search over several columns, the same on PostgreSQL and SQLite.
 *
 * - What the visitor types is literal: `%` and `_` are escaped, so "50%" doesn't match everything.
 * - Translations are searched by field ("translations->en->name"), never as raw JSON text, so a
 *   query like "name" or "en" doesn't match every row through the JSON keys.
 * - PostgreSQL uses ILIKE (trigram indexes speed it up); SQLite gets a Unicode-aware lower()
 *   from AppServiceProvider, so Cyrillic ignores case there too.
 */
final class Search
{
    public const CONTAINS = 'contains';

    public const PREFIX = 'prefix';

    public const EXACT = 'exact';

    /**
     * Adds `(col1 LIKE term OR col2 LIKE term ...)` to the query.
     *
     * @template TQuery of BuilderContract
     *
     * @param  TQuery  $query
     * @param  list<string>  $columns  plain columns or JSON paths ("translations->en->name")
     * @return TQuery
     */
    public static function where(BuilderContract $query, array $columns, string $term, string $mode = self::CONTAINS, string $boolean = 'and'): BuilderContract
    {
        $base = $query instanceof EloquentBuilder ? $query->getQuery() : $query;
        /** @var Builder $base */
        $pattern = self::pattern($term, $mode);

        return $query->where(function ($q) use ($base, $columns, $pattern) {
            foreach ($columns as $column) {
                [$sql, $bindings] = self::condition($base, $column, $pattern);
                $q->orWhereRaw($sql, $bindings);
            }
        }, boolean: $boolean);
    }

    /** One column, as a raw condition with its binding: for callers that build their own groups. */
    public static function condition(Builder $query, string $column, string $pattern): array
    {
        $wrapped = $query->getGrammar()->wrap($column);
        $connection = $query->getConnection();

        $sql = $connection instanceof Connection && $connection->getDriverName() === 'pgsql'
            ? "{$wrapped} ilike ? escape '!'"
            : "lower({$wrapped}) like lower(?) escape '!'";

        return [$sql, [$pattern]];
    }

    /** The LIKE pattern for a term typed by a person: wildcards in it are matched literally. */
    public static function pattern(string $term, string $mode = self::CONTAINS): string
    {
        // "!" rather than a backslash: no driver or SQL parser treats it specially inside a string
        $escaped = str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $term);

        return match ($mode) {
            self::PREFIX => "{$escaped}%",
            self::EXACT => $escaped,
            default => "%{$escaped}%",
        };
    }

    /**
     * JSON paths of translated fields in every supported language.
     *
     * @param  list<string>  $fields
     * @return list<string>
     */
    public static function translations(array $fields, string $column = 'translations', ?string $table = null): array
    {
        $prefix = $table ? "{$table}.{$column}" : $column;
        $paths = [];
        foreach (Locales::SUPPORTED as $locale) {
            foreach ($fields as $field) {
                $paths[] = "{$prefix}->{$locale}->{$field}";
            }
        }

        return $paths;
    }
}
