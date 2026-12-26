<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Artisan;

/**
 * Photos uploaded before thumbnails existed get one, so cards that now ask for thumbnails
 * never show a broken image. No schema change: thumbnails live next to the photos.
 */
return new class extends Migration
{
    public function up(): void
    {
        Artisan::call('images:thumbnails');
    }

    public function down(): void
    {
        // Thumbnails are harmless to keep
    }
};
