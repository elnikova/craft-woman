<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Saved courses (like Marketplace's `favorites` for products) */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('course_favorites', function (Blueprint $table) {
            $table->foreignUuid('user_uuid')->constrained('users', 'uuid')->cascadeOnDelete();
            $table->foreignUuid('course_uuid')->constrained('courses', 'uuid')->cascadeOnDelete();
            $table->timestamp('created_at')->useCurrent();

            $table->primary(['user_uuid', 'course_uuid']);
            $table->index('course_uuid');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('course_favorites');
    }
};
