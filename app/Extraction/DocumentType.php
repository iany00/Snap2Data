<?php

declare(strict_types=1);

namespace App\Extraction;

use App\Extraction\Schema\ReceiptSchema;
use App\Extraction\Schema\Shape;
use App\Extraction\Schema\TimesheetSchema;
use App\Extraction\Validation\ReceiptValidator;
use App\Extraction\Validation\TimesheetValidator;
use App\Extraction\Validation\Tolerances;
use App\Extraction\Validation\Validator;
use DateTimeImmutable;

enum DocumentType: string
{
    case Receipt = 'receipt';
    case Timesheet = 'timesheet';

    public function label(): string
    {
        return match ($this) {
            self::Receipt => 'Receipt',
            self::Timesheet => 'Handwritten timesheet',
        };
    }

    public function shape(): Shape
    {
        return match ($this) {
            self::Receipt => ReceiptSchema::shape(),
            self::Timesheet => TimesheetSchema::shape(),
        };
    }

    /**
     * @return array<string, mixed>
     */
    public function jsonSchema(): array
    {
        return match ($this) {
            self::Receipt => ReceiptSchema::jsonSchema(),
            self::Timesheet => TimesheetSchema::jsonSchema(),
        };
    }

    public function validator(Tolerances $tolerances = new Tolerances, ?DateTimeImmutable $today = null): Validator
    {
        return match ($this) {
            self::Receipt => new ReceiptValidator($tolerances, $today),
            self::Timesheet => new TimesheetValidator($tolerances, $today),
        };
    }
}
