<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('posts', function (Blueprint $t) {
            $t->uuid('uuid')->primary();
            $t->uuid('maker_profile_uuid');
            $t->text('body');
            $t->string('link_url', 500)->nullable();
            // One of the Maker's own products, shown as a card under the post
            $t->uuid('product_uuid')->nullable();
            $t->unsignedInteger('likes_count')->default(0);
            $t->unsignedInteger('comments_count')->default(0);
            $t->timestamp('edited_at')->nullable();
            $t->timestamp('hidden_at')->nullable();
            $t->string('hidden_reason', 500)->nullable();
            $t->timestamps();

            $t->index(['hidden_at', 'created_at']);
            $t->index(['maker_profile_uuid', 'created_at']);
            $t->foreign('maker_profile_uuid')->references('uuid')->on('maker_profiles')->cascadeOnDelete();
        });

        Schema::create('post_images', function (Blueprint $t) {
            $t->uuid('uuid')->primary();
            $t->uuid('post_uuid');
            $t->string('storage_path');
            $t->string('file_url');
            $t->unsignedSmallInteger('sort_order')->default(0);
            $t->timestamps();
            $t->foreign('post_uuid')->references('uuid')->on('posts')->cascadeOnDelete();
        });

        // A like exists or it doesn't: the primary key makes repeated likes harmless (§35)
        Schema::create('post_likes', function (Blueprint $t) {
            $t->uuid('post_uuid');
            $t->uuid('user_uuid');
            $t->timestamp('created_at')->nullable();
            $t->primary(['post_uuid', 'user_uuid']);
            $t->foreign('post_uuid')->references('uuid')->on('posts')->cascadeOnDelete();
            $t->foreign('user_uuid')->references('uuid')->on('users')->cascadeOnDelete();
        });

        Schema::create('post_comments', function (Blueprint $t) {
            $t->uuid('uuid')->primary();
            $t->uuid('post_uuid');
            $t->uuid('user_uuid');
            $t->text('body');
            $t->timestamp('hidden_at')->nullable();
            $t->string('hidden_reason', 500)->nullable();
            $t->timestamps();
            $t->index(['post_uuid', 'created_at']);
            $t->foreign('post_uuid')->references('uuid')->on('posts')->cascadeOnDelete();
            $t->foreign('user_uuid')->references('uuid')->on('users')->cascadeOnDelete();
        });

        Schema::create('maker_follows', function (Blueprint $t) {
            $t->uuid('maker_profile_uuid');
            $t->uuid('user_uuid');
            $t->timestamp('created_at')->nullable();
            $t->primary(['maker_profile_uuid', 'user_uuid']);
            $t->index('user_uuid');
            $t->foreign('maker_profile_uuid')->references('uuid')->on('maker_profiles')->cascadeOnDelete();
            $t->foreign('user_uuid')->references('uuid')->on('users')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('maker_follows');
        Schema::dropIfExists('post_comments');
        Schema::dropIfExists('post_likes');
        Schema::dropIfExists('post_images');
        Schema::dropIfExists('posts');
    }
};
