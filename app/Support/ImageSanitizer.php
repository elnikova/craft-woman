<?php

namespace App\Support;

use GdImage;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

/**
 * Stores an uploaded photo the way the public should see it: re-encoded with GD, so EXIF and
 * other metadata (camera, GPS location of the maker's home) are dropped; turned upright from the
 * EXIF orientation; and scaled down so the longest side is at most MAX_SIDE pixels.
 *
 * Used for product images, course and workshop covers and community post photos.
 * Downloadable product files and course materials are stored untouched.
 */
final class ImageSanitizer
{
    public const MAX_SIDE = 2000;

    private const QUALITY = 85;

    /** @return string the stored path on the disk */
    public static function store(UploadedFile $file, string $directory, string $disk): string
    {
        $mime = (string) $file->getMimeType();
        $image = @imagecreatefromstring((string) file_get_contents($file->getRealPath()));

        if (! $image instanceof GdImage || ! in_array($mime, ['image/jpeg', 'image/png', 'image/webp'], true)) {
            // Validation lets only real JPEG/PNG/WebP through, so this is a safety net, not a path
            Log::warning('Image could not be re-encoded; stored as uploaded', ['mime' => $mime]);

            return $file->store($directory, $disk);
        }

        $image = self::upright($image, $file, $mime);
        $image = self::fit($image);
        $bytes = self::encode($image, $mime);
        imagedestroy($image);

        $path = trim($directory, '/').'/'.$file->hashName();
        Storage::disk($disk)->put($path, $bytes);

        return $path;
    }

    /** Apply the EXIF orientation before the metadata is thrown away (needs the exif extension) */
    private static function upright(GdImage $image, UploadedFile $file, string $mime): GdImage
    {
        if ($mime !== 'image/jpeg' || ! function_exists('exif_read_data')) {
            return $image;
        }
        $orientation = (int) (@exif_read_data($file->getRealPath())['Orientation'] ?? 1);

        $rotated = match ($orientation) {
            3 => imagerotate($image, 180, 0),
            6 => imagerotate($image, -90, 0),
            8 => imagerotate($image, 90, 0),
            default => $image,
        };
        if ($rotated instanceof GdImage && $rotated !== $image) {
            imagedestroy($image);

            return $rotated;
        }

        return $image;
    }

    private static function fit(GdImage $image): GdImage
    {
        $w = imagesx($image);
        $h = imagesy($image);
        if (max($w, $h) <= self::MAX_SIDE) {
            return $image;
        }
        $scale = self::MAX_SIDE / max($w, $h);
        $scaled = imagescale($image, max(1, (int) round($w * $scale)), max(1, (int) round($h * $scale)), IMG_BICUBIC);
        if (! $scaled instanceof GdImage) {
            return $image;
        }
        imagedestroy($image);

        return $scaled;
    }

    private static function encode(GdImage $image, string $mime): string
    {
        ob_start();
        match ($mime) {
            'image/png' => (function () use ($image) {
                imagesavealpha($image, true);
                imagepng($image, null, 6);
            })(),
            'image/webp' => (function () use ($image) {
                imagesavealpha($image, true);
                imagewebp($image, null, self::QUALITY);
            })(),
            default => imagejpeg($image, null, self::QUALITY),
        };

        return (string) ob_get_clean();
    }
}
