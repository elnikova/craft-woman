<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;

/**
 * GIN trigram indexes for the substring search in App\Support\Search (`ILIKE '%term%'`).
 * PostgreSQL only: on SQLite (tests without Docker) these are no-ops.
 */
final class TrigramIndex
{
    /**
     * @param  array<string, string>  $indexes  index name => indexed expression, written as Search queries it
     */
    public static function create(string $table, array $indexes): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }
        DB::statement('create extension if not exists pg_trgm');
        foreach ($indexes as $name => $expression) {
            DB::statement("create index if not exists {$name} on {$table} using gin (({$expression}) gin_trgm_ops)");
        }
    }

    /** @param  list<string>  $names */
    public static function drop(array $names): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }
        foreach ($names as $name) {
            DB::statement("drop index if exists {$name}");
        }
    }

    /**
     * Expressions for a column and its translations in every language, as the query grammar writes them.
     *
     * @return array<string, string>
     */
    public static function withTranslations(string $table, string $column): array
    {
        $grammar = DB::connection()->getQueryGrammar();
        $indexes = ["{$table}_{$column}_trgm" => $grammar->wrap($column)];
        foreach (Search::translations([$column]) as $path) {
            $locale = explode('->', $path)[1];
            $indexes["{$table}_{$column}_{$locale}_trgm"] = $grammar->wrap($path);
        }

        return $indexes;
    }
}
