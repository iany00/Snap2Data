<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Extraction\DocumentType;
use App\Extraction\Export\CsvExporter;
use App\Extraction\FieldStatus;
use App\Extraction\Validation\Tolerances;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;

/**
 * Re-checks a document the user has corrected. The same PHP rules as for the
 * model's reading: there is one implementation, not a TypeScript copy.
 */
final class ValidationController
{
    public function __construct(private Tolerances $tolerances) {}

    public function validate(Request $request): JsonResponse
    {
        [$type, $document] = $this->input($request);

        return response()->json([
            'fields' => $type->validator($this->tolerances)->validate($document)->toArray(),
        ]);
    }

    /**
     * The CSV carries the same statuses as the screen: the rules, plus the
     * Haiku/Sonnet disagreements the user has not edited yet (sent back by
     * the page, which got them with the result).
     */
    public function csv(Request $request): Response
    {
        [$type, $document] = $this->input($request);
        $report = $type->validator($this->tolerances)->validate($document);

        $request->validate([
            'disagreements' => ['sometimes', 'array', 'max:500'],
            'disagreements.*' => ['string', 'max:500'],
        ]);
        foreach ((array) $request->input('disagreements', []) as $path => $reason) {
            if (is_string($path) && is_string($reason) && $type->shape()->has($path)) {
                $report->mark($path, FieldStatus::Suspect, $reason);
            }
        }

        return response(CsvExporter::export($type, $document, $report), 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="snap2data-'.$type->value.'.csv"',
        ]);
    }

    /**
     * @return array{DocumentType, array<mixed>}
     */
    private function input(Request $request): array
    {
        $request->validate([
            'type' => ['required', Rule::enum(DocumentType::class)],
            'document' => ['required', 'array'],
            'document.lines' => ['sometimes', 'array', 'max:200'],
            'document.vat_rates' => ['sometimes', 'array', 'max:20'],
            'document.unreadable_fields' => ['sometimes', 'array', 'max:500'],
        ]);

        $document = $request->input('document');

        return [
            DocumentType::from($request->string('type')->toString()),
            is_array($document) ? $document : [],
        ];
    }
}
