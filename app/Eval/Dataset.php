<?php

declare(strict_types=1);

namespace App\Eval;

use App\Extraction\DocumentType;
use RuntimeException;

/**
 * eval/dataset/{receipt|timesheet}/{dev|frozen}/{name}.{jpg|png|webp} with a
 * hand-written {name}.json next to each image.
 *
 * "dev" images are the ones prompts are tuned on. "frozen" images are only
 * ever used for the numbers in the README.
 */
final class Dataset
{
    public const SPLITS = ['dev', 'frozen'];

    /**
     * @return list<DatasetItem>
     */
    public static function load(string $root, string $split, ?DocumentType $only = null): array
    {
        if (! in_array($split, self::SPLITS, true)) {
            throw new RuntimeException("Unknown split [{$split}]; use dev or frozen.");
        }

        $items = [];
        foreach (DocumentType::cases() as $type) {
            if ($only !== null && $type !== $only) {
                continue;
            }
            $dir = "{$root}/{$type->value}/{$split}";
            $images = glob("{$dir}/*.{jpg,jpeg,png,webp}", GLOB_BRACE) ?: [];
            sort($images);

            foreach ($images as $image) {
                $name = pathinfo($image, PATHINFO_FILENAME);
                $truthPath = "{$dir}/{$name}.json";
                if (! is_file($truthPath)) {
                    throw new RuntimeException("{$image} has no ground truth file {$name}.json");
                }
                $truth = json_decode((string) file_get_contents($truthPath), true);
                if (! is_array($truth)) {
                    throw new RuntimeException("{$truthPath} is not a JSON object");
                }
                $items[] = new DatasetItem($type, $split, $name, $image, $truth);
            }
        }

        return $items;
    }
}
