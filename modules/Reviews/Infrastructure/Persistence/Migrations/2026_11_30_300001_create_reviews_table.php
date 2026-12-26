<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('reviews', function (Blueprint $t) {
            $t->uuid('uuid')->primary();
            $t->uuid('user_uuid');
            $t->string('target_type', 16);
            $t->uuid('target_uuid');
            $t->uuid('maker_profile_uuid');
            $t->unsignedTinyInteger('rating');
            $t->text('body')->nullable();
            $t->timestamp('edited_at')->nullable();
            $t->text('reply')->nullable();
            $t->timestamp('replied_at')->nullable();
            $t->timestamp('hidden_at')->nullable();
            $t->string('hidden_reason', 500)->nullable();
            $t->timestamps();

            // One review per customer per target (decision 56.5); editing replaces it
            $t->unique(['user_uuid', 'target_type', 'target_uuid']);
            $t->index(['target_type', 'target_uuid', 'hidden_at']);
            $t->index(['maker_profile_uuid', 'created_at']);
            $t->foreign('user_uuid')->references('uuid')->on('users')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('reviews');
    }
};
