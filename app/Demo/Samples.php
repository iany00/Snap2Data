<?php

declare(strict_types=1);

namespace App\Demo;

/**
 * The sample images on the landing page and their precomputed results.
 *
 * resources/samples/samples.json lists them; `php artisan snap2data:samples`
 * reads each source image from the eval set, writes the resized copy to
 * public/samples/{slug}.jpg and the result to resources/samples/results/{slug}.json.
 * Results are frozen until that command runs again, so the demo stays stable
 * and costs nothing to show.
 *
 * @phpstan-type Sample array{slug: string, type: string, title: string, source: string}
 */
final class Samples
{
    /**
     * @return list<Sample>
     */
    public static function manifest(): array
    {
        $path = resource_path('samples/samples.json');
        $raw = is_file($path) ? file_get_contents($path) : false;
        $items = $raw === false ? null : json_decode($raw, true);

        if (! is_array($items)) {
            return [];
        }

        $samples = [];
        foreach ($items as $item) {
            if (is_array($item) && is_string($item['slug'] ?? null) && preg_match('/^[a-z0-9-]+$/', $item['slug']) === 1
                && is_string($item['type'] ?? null) && is_string($item['title'] ?? null) && is_string($item['source'] ?? null)) {
                $samples[] = ['slug' => $item['slug'], 'type' => $item['type'], 'title' => $item['title'], 'source' => $item['source']];
            }
        }

        return $samples;
    }

    /**
     * Samples that have both a public image and a precomputed result.
     *
     * @return list<array{slug: string, type: string, title: string, image: string}>
     */
    public static function available(): array
    {
        $available = [];
        foreach (self::manifest() as $sample) {
            if (is_file(self::imagePath($sample['slug'])) && is_file(self::resultPath($sample['slug']))) {
                $available[] = [
                    'slug' => $sample['slug'],
                    'type' => $sample['type'],
                    'title' => $sample['title'],
                    'image' => '/samples/'.$sample['slug'].'.jpg',
                ];
            }
        }

        return $available;
    }

    /**
     * @return array<mixed>|null
     */
    public static function result(string $slug): ?array
    {
        if (preg_match('/^[a-z0-9-]+$/', $slug) !== 1 || ! is_file(self::resultPath($slug))) {
            return null;
        }

        $raw = file_get_contents(self::resultPath($slug));
        $result = $raw === false ? null : json_decode($raw, true);

        return is_array($result) ? $result : null;
    }

    public static function imagePath(string $slug): string
    {
        return public_path("samples/{$slug}.jpg");
    }

    public static function resultPath(string $slug): string
    {
        return resource_path("samples/results/{$slug}.json");
    }
}
