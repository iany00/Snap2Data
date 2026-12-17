<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Demo\CostBudget;
use App\Demo\ImageIntake;
use App\Demo\JobStore;
use App\Demo\RejectedImage;
use App\Extraction\Cascade\Strategy;
use App\Extraction\Claude\ModelCatalog;
use App\Extraction\DocumentType;
use App\Jobs\ExtractDocument;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\Rule;
use Throwable;

final class DocumentController
{
    public function store(Request $request, ImageIntake $intake, CostBudget $budget, JobStore $store, ModelCatalog $models): JsonResponse
    {
        $request->validate([
            'type' => ['required', Rule::enum(DocumentType::class)],
            'image' => ['required', 'file', 'max:'.intdiv(config()->integer('snap2data.image.max_bytes'), 1024)],
        ]);

        $file = $request->file('image');
        $bytes = $file instanceof UploadedFile ? $file->get() : false;
        if (! is_string($bytes)) {
            return response()->json(['error' => 'unreadable', 'message' => 'The upload could not be read.'], 422);
        }

        try {
            $jpeg = $intake->prepare($bytes);
        } catch (RejectedImage $e) {
            return response()->json(['error' => $e->reason, 'message' => $e->getMessage()], 422);
        }

        // Reserve the worst case for both models before anything is queued.
        $reservation = Strategy::Cascade->worstCaseCost($models);
        $day = $budget->dayKey();
        if (! $budget->reserve($reservation, $day)) {
            return response()->json([
                'error' => 'budget_exhausted',
                'message' => 'The demo has reached its spending limit for today. The sample images still work.',
            ], 429);
        }

        try {
            $id = $store->create(
                JobStore::ownerFor($request->session()->getId()),
                DocumentType::from($request->string('type')->toString()),
                $jpeg,
                $day,
                $reservation,
            );
            ExtractDocument::dispatch($id);
        } catch (Throwable $e) {
            $budget->settle($day, $reservation, 0); // nothing was sent to the API
            throw $e;
        }

        return response()->json(['id' => $id], 202);
    }

    public function show(Request $request, string $id, JobStore $store): JsonResponse
    {
        $job = $store->findFor($id, JobStore::ownerFor($request->session()->getId()));

        if ($job === null) {
            return response()->json(['error' => 'not_found', 'message' => 'This result has expired or does not exist.'], 404);
        }

        return response()->json([
            'status' => $job['status'],
            'stage' => $job['stage'],
            'result' => $job['result'],
            'error' => $job['error'],
        ]);
    }
}
