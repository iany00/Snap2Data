<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Demo\Samples;
use Illuminate\Http\JsonResponse;

final class SampleController
{
    public function __invoke(string $slug): JsonResponse
    {
        $result = Samples::result($slug);

        return $result === null
            ? response()->json(['error' => 'not_found', 'message' => 'Unknown sample.'], 404)
            : response()->json(['status' => 'done', 'result' => $result]);
    }
}
