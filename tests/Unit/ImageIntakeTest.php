<?php

declare(strict_types=1);

use App\Demo\ImageIntake;
use App\Demo\RejectedImage;

function intake(int $maxPixels = 40_000_000): ImageIntake
{
    return new ImageIntake(maxBytes: 1024 * 1024, maxPixels: $maxPixels, maxLongEdge: 1600, jpegQuality: 85);
}

/**
 * A PNG with only a header claiming the given size: enough for
 * getimagesize(), never decodable.
 */
function pngHeader(int $width, int $height): string
{
    $ihdr = pack('NNCCCCC', $width, $height, 8, 2, 0, 0, 0);

    return "\x89PNG\r\n\x1A\n".pack('N', 13).'IHDR'.$ihdr.pack('N', crc32('IHDR'.$ihdr));
}

function rejectionOf(callable $fn): ?string
{
    try {
        $fn();
    } catch (RejectedImage $e) {
        return $e->reason;
    }

    return null;
}

it('detects the real type from magic bytes', function (): void {
    expect(ImageIntake::sniff("\xFF\xD8\xFF\xE0rest"))->toBe('image/jpeg')
        ->and(ImageIntake::sniff(pngHeader(1, 1)))->toBe('image/png')
        ->and(ImageIntake::sniff('RIFF1234WEBPVP8 '))->toBe('image/webp')
        ->and(ImageIntake::sniff('%PDF-1.7'))->toBeNull()
        ->and(ImageIntake::sniff('<svg xmlns="http://www.w3.org/2000/svg"/>'))->toBeNull();
});

it('rejects files that are not JPEG, PNG or WebP, whatever their name', function (): void {
    expect(rejectionOf(fn () => intake()->prepare('%PDF-1.7 ...')))->toBe('unsupported_type');
});

it('rejects too many pixels from the header, before decoding anything', function (): void {
    // 20 000 × 20 000 = 400 MP, declared in 33 bytes: a decompression bomb.
    expect(rejectionOf(fn () => intake()->prepare(pngHeader(20_000, 20_000))))->toBe('too_many_pixels');
});

it('rejects files over the size limit', function (): void {
    expect(rejectionOf(fn () => intake()->prepare("\xFF\xD8\xFF".str_repeat('x', 1024 * 1024))))->toBe('too_large');
});

it('shrinks the image, re-encodes it as JPEG and drops EXIF', function (): void {
    $image = imagecreatetruecolor(3000, 2000);
    ob_start();
    imagejpeg($image);
    $jpeg = (string) ob_get_clean();
    // Splice an APP1/EXIF segment right after the SOI marker.
    $exif = "Exif\0\0".'GPS 45.0 N 25.0 E';
    $withExif = "\xFF\xD8\xFF\xE1".pack('n', strlen($exif) + 2).$exif.substr($jpeg, 2);

    $out = intake()->prepare($withExif);
    $size = getimagesizefromstring($out);

    expect(ImageIntake::sniff($out))->toBe('image/jpeg')
        ->and([$size[0] ?? 0, $size[1] ?? 0])->toBe([1600, 1067])
        ->and($out)->not->toContain('GPS 45.0');
})->skip(! extension_loaded('gd'), 'needs ext-gd (run the suite in Docker)');
