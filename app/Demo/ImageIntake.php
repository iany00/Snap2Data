<?php

declare(strict_types=1);

namespace App\Demo;

use Intervention\Image\Drivers\Gd\Driver as GdDriver;
use Intervention\Image\Encoders\JpegEncoder;
use Intervention\Image\ImageManager;
use Throwable;

/**
 * Turns an untrusted upload into a small, clean JPEG:
 * real type from magic bytes → pixel count from the header, before any
 * decoding → decode, apply EXIF orientation, shrink → re-encode as JPEG,
 * which drops EXIF and GPS metadata.
 */
final readonly class ImageIntake
{
    public function __construct(
        private int $maxBytes,
        private int $maxPixels,
        private int $maxLongEdge,
        private int $jpegQuality,
    ) {}

    /**
     * The same checks, resized to another long edge (the eval compares 1,600 and 2,576 px).
     */
    public function withMaxLongEdge(int $maxLongEdge): self
    {
        return new self($this->maxBytes, $this->maxPixels, $maxLongEdge, $this->jpegQuality);
    }

    /**
     * @return 'image/jpeg'|'image/png'|'image/webp'|null
     */
    public static function sniff(string $bytes): ?string
    {
        return match (true) {
            str_starts_with($bytes, "\xFF\xD8\xFF") => 'image/jpeg',
            str_starts_with($bytes, "\x89PNG\r\n\x1A\n") => 'image/png',
            str_starts_with($bytes, 'RIFF') && substr($bytes, 8, 4) === 'WEBP' => 'image/webp',
            default => null,
        };
    }

    /**
     * @throws RejectedImage
     */
    public function prepare(string $bytes): string
    {
        if (strlen($bytes) > $this->maxBytes) {
            throw new RejectedImage('too_large', 'The image is larger than '.intdiv($this->maxBytes, 1024 * 1024).' MB.');
        }

        if (self::sniff($bytes) === null) {
            throw new RejectedImage('unsupported_type', 'Only JPEG, PNG and WebP images are accepted.');
        }

        // Reads only the header: the pixels are not decoded yet.
        $size = @getimagesizefromstring($bytes);
        if ($size === false || $size[0] < 1 || $size[1] < 1) {
            throw new RejectedImage('unreadable', 'The image could not be read.');
        }

        if ($this->maxPixels < $size[0] * $size[1]) {
            throw new RejectedImage('too_many_pixels', sprintf('The image has more than %d megapixels.', intdiv($this->maxPixels, 1_000_000)));
        }

        try {
            $image = ImageManager::usingDriver(GdDriver::class)->decodeBinary($bytes);
            $image->scaleDown($this->maxLongEdge, $this->maxLongEdge);

            return (string) $image->encode(new JpegEncoder(quality: $this->jpegQuality, strip: true));
        } catch (Throwable) {
            throw new RejectedImage('unreadable', 'The image could not be decoded.');
        }
    }
}
