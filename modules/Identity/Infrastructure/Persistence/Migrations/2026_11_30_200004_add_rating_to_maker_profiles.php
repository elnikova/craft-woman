<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Denormalized from published reviews (Reviews module, RatingChanged event) for listing and sorting. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('maker_profiles', function (Blueprint $t) {
            $t->decimal('rating_avg', 2, 1)->nullable();
            $t->unsignedInteger('rating_count')->default(0);
        });
    }

    public function down(): void
    {
        Schema::table('maker_profiles', fn (Blueprint $t) => $t->dropColumn(['rating_avg', 'rating_count']));
    }
};
