<?php

namespace App\Console\Commands;

use App\Support\ImageSanitizer;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

/**
 * Creates thumbnails for photos stored before thumbnails existed. Safe to run again:
 * photos that already have one are skipped.
 */
class MakeImageThumbnails extends Command
{
    /** Folders of the public disk that hold photos (see ImageSanitizer callers) */
    public const FOLDERS = ['products', 'posts', 'course-covers', 'workshop-covers'];

    protected $signature = 'images:thumbnails';

    protected $description = 'Create missing thumbnails for product photos, covers and community photos';

    public function handle(): int
    {
        $disk = 'public';
        $made = 0;
        foreach (self::FOLDERS as $folder) {
            foreach (Storage::disk($disk)->allFiles($folder) as $path) {
                if (str_contains(basename($path), '.thumb')) {
                    continue;
                }
                $made += ImageSanitizer::makeThumbnail($disk, $path) ? 1 : 0;
            }
        }
        $this->info("Thumbnails created: {$made}");

        return self::SUCCESS;
    }
}
