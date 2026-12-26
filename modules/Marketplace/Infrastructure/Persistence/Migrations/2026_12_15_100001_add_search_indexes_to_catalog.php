<?php

use App\Support\TrigramIndex;
use Illuminate\Database\Migrations\Migration;

/** Fast substring search (App\Support\Search) on PostgreSQL. */
return new class extends Migration
{
    public function up(): void
    {
        TrigramIndex::create('products', TrigramIndex::withTranslations('products', 'name'));
        TrigramIndex::create('categories', TrigramIndex::withTranslations('categories', 'name'));
        TrigramIndex::create('tags', ['tags_name_trgm' => '"name"']);
    }

    public function down(): void
    {
        TrigramIndex::drop([...array_keys(TrigramIndex::withTranslations('products', 'name')), ...array_keys(TrigramIndex::withTranslations('categories', 'name')), 'tags_name_trgm']);
    }
};
