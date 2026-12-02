<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Saved workshops (like Marketplace's `favorites` for products) */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('workshop_favorites', function (Blueprint $table) {
            $table->foreignUuid('user_uuid')->constrained('users', 'uuid')->cascadeOnDelete();
            $table->foreignUuid('workshop_uuid')->constrained('workshops', 'uuid')->cascadeOnDelete();
            $table->timestamp('created_at')->useCurrent();

            $table->primary(['user_uuid', 'workshop_uuid']);
            $table->index('workshop_uuid');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('workshop_favorites');
    }
};
