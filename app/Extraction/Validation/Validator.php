<?php

declare(strict_types=1);

namespace App\Extraction\Validation;

use App\Extraction\FieldStatus;
use App\Extraction\Schema\Shape;
use App\Extraction\Support\Dates;
use App\Extraction\Support\Values;
use App\Extraction\ValidationReport;
use DateTimeImmutable;

/**
 * Checks that can be verified from the document itself: arithmetic, formats,
 * and whether required fields were read. Pure PHP; no model, no framework.
 * The model's own confidence is never an input.
 */
abstract class Validator
{
    /**
     * The latest date a document can carry: the server's today plus one day,
     * so a receipt from just after midnight in a timezone ahead of the
     * server's (UTC) is not called "in the future".
     */
    protected readonly DateTimeImmutable $latestDate;

    public function __construct(
        protected readonly Tolerances $tolerances = new Tolerances,
        ?DateTimeImmutable $today = null,
    ) {
        $this->latestDate = ($today ?? new DateTimeImmutable)->setTime(0, 0)->modify('+1 day');
    }

    abstract public function shape(): Shape;

    /**
     * Reads $values[$key] as a date: invalid if it is not YYYY-MM-DD or lies in
     * the future. Returns the date when it parses.
     *
     * @param  array<mixed>  $values  the document or one of its rows
     */
    protected function checkDate(array $values, string $key, string $path, ValidationReport $report): ?DateTimeImmutable
    {
        $raw = Values::string($values, $key);
        if ($raw === null) {
            return null;
        }

        $date = Dates::parse($raw);
        if ($date === null) {
            $report->mark($path, FieldStatus::Invalid, 'Not a valid date (YYYY-MM-DD)');
        } elseif ($date > $this->latestDate) {
            $report->mark($path, FieldStatus::Invalid, 'The date is in the future');
        }

        return $date;
    }

    /**
     * @param  array<mixed>  $document
     */
    abstract protected function rules(array $document, ValidationReport $report): void;

    /**
     * @param  array<mixed>  $document
     */
    public function validate(array $document): ValidationReport
    {
        $report = new ValidationReport;
        $this->presence($document, $report);
        $this->rules($document, $report);

        return $report;
    }

    /**
     * @param  array<mixed>  $document
     */
    private function presence(array $document, ValidationReport $report): void
    {
        $shape = $this->shape();
        $unreadable = Values::strings($document, 'unreadable_fields');

        foreach ($shape->flatten($document) as $path => $value) {
            $flagged = in_array($path, $unreadable, true);

            if (Values::isEmpty($value)) {
                match (true) {
                    $flagged => $report->mark($path, FieldStatus::Unreadable, 'The model could not read it'),
                    $shape->isRequired($path) => $report->mark($path, FieldStatus::Unreadable, 'Required, but empty'),
                    default => $report->mark($path, FieldStatus::Ok),
                };
            } else {
                $report->mark($path, $flagged ? FieldStatus::Suspect : FieldStatus::Ok, $flagged ? 'The model flagged it as hard to read' : null);
            }
        }

        foreach (array_keys($shape->collections) as $collection) {
            if (! $shape->isRequired($collection)) {
                continue;
            }
            Values::rows($document, $collection) === []
                ? $report->mark($collection, FieldStatus::Unreadable, 'No rows were read')
                : $report->mark($collection, FieldStatus::Ok);
        }
    }
}
