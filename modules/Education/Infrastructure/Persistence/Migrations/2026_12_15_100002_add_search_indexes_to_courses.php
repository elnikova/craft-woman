<?php

use App\Support\TrigramIndex;
use Illuminate\Database\Migrations\Migration;

/** Fast substring search (App\Support\Search) on PostgreSQL. */
return new class extends Migration
{
    public function up(): void
    {
        TrigramIndex::create('courses', TrigramIndex::withTranslations('courses', 'name'));
    }

    public function down(): void
    {
        TrigramIndex::drop(array_keys(TrigramIndex::withTranslations('courses', 'name')));
    }
};
