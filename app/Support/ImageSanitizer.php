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
 * Next to each photo goes a thumbnail (longest side THUMB_SIDE, "name.thumb.jpg") for cards and
 * lists, so a catalog page doesn't download full-size photos. `php artisan images:thumbnails`
 * creates the missing ones for photos stored before thumbnails existed.
 *
 * Used for product images, course and workshop covers and community post photos.
 * Downloadable product files and course materials are stored untouched.
 */
final class ImageSanitizer
{
    public const MAX_SIDE = 2000;

    /** Cards are up to ~320 CSS px wide: 640 px is sharp on 2x screens */
    public const THUMB_SIDE = 640;

    private const QUALITY = 85;

    /** @return string the stored path on the disk */
    public static function store(UploadedFile $file, string $directory, string $disk): string
    {
        $mime = (string) $file->getMimeType();
        $image = @imagecreatefromstring((string) file_get_contents($file->getRealPath()));

        if (! $image instanceof GdImage || ! in_array($mime, ['image/jpeg', 'image/png', 'image/webp'], true)) {
            // Validation lets only real JPEG/PNG/WebP through, so this is a safety net, not a path
            Log::warning('Image could not be re-encoded; stored as uploaded', ['mime' => $mime]);
            $path = (string) $file->store($directory, $disk);
            Storage::disk($disk)->copy($path, self::thumbnailPath($path));

            return $path;
        }

        $image = self::fit(self::upright($image, $file, $mime), self::MAX_SIDE);
        $path = trim($directory, '/').'/'.$file->hashName();
        Storage::disk($disk)->put($path, self::encode($image, $mime));

        $thumb = self::fit($image, self::THUMB_SIDE);
        Storage::disk($disk)->put(self::thumbnailPath($path), self::encode($thumb, $mime));
        imagedestroy($thumb);

        return $path;
    }

    /** "products/abc/x1.jpg" → "products/abc/x1.thumb.jpg" */
    public static function thumbnailPath(string $path): string
    {
        $dot = strrpos($path, '.');
        $slash = strrpos($path, '/');

        return $dot !== false && ($slash === false || $dot > $slash)
            ? substr($path, 0, $dot).'.thumb'.substr($path, $dot)
            : $path.'.thumb';
    }

    public static function thumbnailUrl(string $disk, ?string $path): ?string
    {
        return $path ? Storage::disk($disk)->url(self::thumbnailPath($path)) : null;
    }

    /**
     * Makes the thumbnail of an already stored photo. False when there is nothing to do
     * (it exists) or the photo can't be read.
     */
    public static function makeThumbnail(string $disk, string $path): bool
    {
        $storage = Storage::disk($disk);
        $target = self::thumbnailPath($path);
        if ($storage->exists($target) || ! $storage->exists($path)) {
            return false;
        }
        $bytes = (string) $storage->get($path);
        $image = @imagecreatefromstring($bytes);
        $mime = (new \finfo(FILEINFO_MIME_TYPE))->buffer($bytes) ?: '';
        if (! $image instanceof GdImage || ! in_array($mime, ['image/jpeg', 'image/png', 'image/webp'], true)) {
            return false;
        }
        $thumb = self::fit($image, self::THUMB_SIDE);
        $storage->put($target, self::encode($thumb, $mime));
        imagedestroy($thumb);

        return true;
    }

    /**
     * Deletes photos together with their thumbnails.
     *
     * @param  string|list<string>  $paths
     */
    public static function delete(string $disk, string|array $paths): void
    {
        $paths = array_values(array_filter((array) $paths));
        if ($paths !== []) {
            Storage::disk($disk)->delete([...$paths, ...array_map(self::thumbnailPath(...), $paths)]);
        }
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

    /**
     * Scales down so the longest side is at most $side. Returns a new image when it scaled
     * (the original is kept for the caller), or the same one when it already fits.
     */
    private static function fit(GdImage $image, int $side): GdImage
    {
        $w = imagesx($image);
        $h = imagesy($image);
        if (max($w, $h) <= $side) {
            return $image;
        }
        $scale = $side / max($w, $h);
        $scaled = imagescale($image, max(1, (int) round($w * $scale)), max(1, (int) round($h * $scale)), IMG_BICUBIC);

        return $scaled instanceof GdImage ? $scaled : $image;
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
