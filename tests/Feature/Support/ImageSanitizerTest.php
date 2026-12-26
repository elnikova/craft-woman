<?php

use App\Support\ImageSanitizer;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

/** A JPEG with an EXIF block that says "rotate 90° clockwise" and carries a marker string */
function jpegWithExif(int $w, int $h): UploadedFile
{
    $img = imagecreatetruecolor($w, $h);
    ob_start();
    imagejpeg($img);
    $jpeg = (string) ob_get_clean();

    // TIFF header (big-endian) + one IFD entry: Orientation (0x0112), SHORT, 1 value = 6; then a marker
    $tiff = "MM\x00\x2A\x00\x00\x00\x08"."\x00\x01"."\x01\x12\x00\x03\x00\x00\x00\x01\x00\x06\x00\x00"."\x00\x00\x00\x00".'GPS-SECRET-HOME';
    $app1 = "\xFF\xE1".pack('n', strlen($tiff) + 8)."Exif\x00\x00".$tiff;
    $path = tempnam(sys_get_temp_dir(), 'img').'.jpg';
    file_put_contents($path, substr($jpeg, 0, 2).$app1.substr($jpeg, 2));

    return new UploadedFile($path, 'photo.jpg', 'image/jpeg', null, true);
}

test('photos lose their metadata, stand upright and are scaled down', function () {
    Storage::fake('public');
    $file = jpegWithExif(3000, 1000);
    expect((string) file_get_contents($file->getRealPath()))->toContain('GPS-SECRET-HOME');

    $path = ImageSanitizer::store($file, 'products/x', 'public');

    $bytes = Storage::disk('public')->get($path);
    expect($bytes)->not->toContain('GPS-SECRET-HOME')->not->toContain('Exif');
    [$w, $h] = getimagesizefromstring($bytes);
    // Rotated to portrait, then the long side capped
    expect([$w, $h])->toBe([667, ImageSanitizer::MAX_SIDE]);
    expect($path)->toStartWith('products/x/')->toEndWith('.jpg');
});

test('small PNGs keep their size and format', function () {
    Storage::fake('public');
    $path = ImageSanitizer::store(UploadedFile::fake()->image('a.png', 400, 300), 'posts/y', 'public');

    expect(getimagesizefromstring(Storage::disk('public')->get($path)))->toMatchArray([0 => 400, 1 => 300, 'mime' => 'image/png']);
});

test('stores a small thumbnail next to each photo and deletes both together', function () {
    Storage::fake('public');

    $path = ImageSanitizer::store(UploadedFile::fake()->image('big.jpg', 1600, 1200), 'products/x', 'public');
    $thumb = ImageSanitizer::thumbnailPath($path);

    expect($thumb)->toEndWith('.thumb.jpg');
    [$w, $h] = getimagesizefromstring(Storage::disk('public')->get($thumb));
    expect([$w, $h])->toBe([640, 480]);

    ImageSanitizer::delete('public', $path);
    Storage::disk('public')->assertMissing($path);
    Storage::disk('public')->assertMissing($thumb);
});

test('creates missing thumbnails for photos stored before thumbnails existed', function () {
    Storage::fake('public');
    $old = UploadedFile::fake()->image('old.png', 900, 300)->storeAs('posts/p1', 'old.png', 'public');

    $this->artisan('images:thumbnails')->expectsOutput('Thumbnails created: 1')->assertSuccessful();
    [$w] = getimagesizefromstring(Storage::disk('public')->get('posts/p1/old.thumb.png'));
    expect($w)->toBe(640);

    // Running again changes nothing
    $this->artisan('images:thumbnails')->expectsOutput('Thumbnails created: 0')->assertSuccessful();
    expect(Storage::disk('public')->allFiles('posts'))->toHaveCount(2);
    expect($old)->toBe('posts/p1/old.png');
});
