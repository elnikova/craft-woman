<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Laravel's database channel; users have UUID keys
        Schema::create('notifications', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->string('type', 64);
            $t->uuidMorphs('notifiable');
            $t->text('data');
            $t->timestamp('read_at')->nullable();
            $t->timestamps();
            $t->index(['notifiable_type', 'notifiable_id', 'read_at']);
        });

        // Only choices that differ from the type's default are stored
        Schema::create('notification_preferences', function (Blueprint $t) {
            $t->uuid('user_uuid');
            $t->string('type', 64);
            $t->string('channel', 16);
            $t->boolean('enabled');
            $t->timestamps();
            $t->primary(['user_uuid', 'type', 'channel']);
            $t->foreign('user_uuid')->references('uuid')->on('users')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('notification_preferences');
        Schema::dropIfExists('notifications');
    }
};
