<?php

use App\Support\TrigramIndex;
use Illuminate\Database\Migrations\Migration;

/** Fast substring search (App\Support\Search) on PostgreSQL. */
return new class extends Migration
{
    public function up(): void
    {
        TrigramIndex::create('maker_profiles', ['maker_profiles_display_name_trgm' => '"display_name"']);
    }

    public function down(): void
    {
        TrigramIndex::drop(['maker_profiles_display_name_trgm']);
    }
};
