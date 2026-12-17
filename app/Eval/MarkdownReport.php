<?php

declare(strict_types=1);

namespace App\Eval;

use App\Extraction\Support\Nanodollars;

/**
 * The tables for docs/eval-results.md and the README: every count as x / y,
 * the mean over runs and the range (min–max).
 */
final class MarkdownReport
{
    /**
     * @param  array<string, list<RunMetrics>>  $results  configuration name => one RunMetrics per run
     */
    public static function render(array $results, string $split, string $date): string
    {
        $first = array_values($results)[0][0] ?? null;
        $documents = $first === null ? 0 : $first->documents;
        $runs = count(array_values($results)[0] ?? []);

        $out = "## Eval results\n\n";
        $out .= "Split: `{$split}` · n = {$documents} documents · {$runs} runs per configuration · {$date}\n\n";
        $out .= "> n = {$documents}: indicative only. Differences of a few fields are not significant.\n\n";
        $out .= "| Configuration | Fields correct | Lines correct | Documents fully correct | Misreads caught | Misreads missed (shown as ok) | False alarms | Escalated | Failed readings | Cost / document | Latency p50 / p95 |\n";
        $out .= "|---|---|---|---|---|---|---|---|---|---|---|\n";

        foreach ($results as $name => $runs) {
            $out .= sprintf(
                "| `%s` | %s | %s | %s | %s | %s | %s | %s | %s | %s | %s |\n",
                $name,
                self::ratio($runs, fn (RunMetrics $m) => [$m->fieldsCorrect, $m->fields]),
                self::ratio($runs, fn (RunMetrics $m) => [$m->linesCorrect, $m->lines]),
                self::ratio($runs, fn (RunMetrics $m) => [$m->documentsCorrect, $m->documents]),
                self::ratio($runs, fn (RunMetrics $m) => [$m->caught, $m->misreads]),
                self::count($runs, fn (RunMetrics $m) => $m->missed()),
                self::count($runs, fn (RunMetrics $m) => $m->falseAlarms),
                self::ratio($runs, fn (RunMetrics $m) => [$m->escalated, $m->documents]),
                self::count($runs, fn (RunMetrics $m) => $m->failed),
                self::usd($runs),
                self::latency($runs),
            );
        }

        $out .= "\nCells show the mean over runs, with the range in brackets when runs differ.\n";
        $out .= "\"Misreads caught\": wrong fields that were marked suspect, invalid or unreadable. \"Missed\": wrong fields shown as ok.\n";
        $out .= "\"Failed readings\": documents where no model returned a usable reading; their fields count as wrong and caught. Rules: docs/eval-rules.md.\n";

        return $out;
    }

    /**
     * @param  list<RunMetrics>  $runs
     * @param  callable(RunMetrics): array{int, int}  $pick
     */
    private static function ratio(array $runs, callable $pick): string
    {
        $pairs = array_map($pick, $runs);
        $hits = array_column($pairs, 0);
        $totals = array_column($pairs, 1);
        $mean = $hits === [] ? 0 : array_sum($hits) / count($hits);
        // The denominator can vary between runs too (extra rows, number of misreads).
        $total = $totals === [] ? 0 : array_sum($totals) / count($totals);
        $range = self::range($hits);

        return sprintf('%s / %s%s', self::number($mean), self::number($total), $range);
    }

    /**
     * @param  list<RunMetrics>  $runs
     * @param  callable(RunMetrics): int  $pick
     */
    private static function count(array $runs, callable $pick): string
    {
        $values = array_map($pick, $runs);
        $mean = $values === [] ? 0 : array_sum($values) / count($values);
        $range = self::range($values);

        return self::number($mean).$range;
    }

    /**
     * @param  list<RunMetrics>  $runs
     */
    private static function usd(array $runs): string
    {
        $values = array_map(fn (RunMetrics $m): int => $m->costPerDocumentNano(), $runs);
        $mean = $values === [] ? 0 : (int) (array_sum($values) / count($values));

        return '$'.rtrim(rtrim(Nanodollars::toUsd($mean), '0'), '.');
    }

    /**
     * @param  list<RunMetrics>  $runs
     */
    private static function latency(array $runs): string
    {
        $p50 = array_map(fn (RunMetrics $m): int => $m->percentile(50), $runs);
        $p95 = array_map(fn (RunMetrics $m): int => $m->percentile(95), $runs);
        $mean = fn (array $v): float => $v === [] ? 0.0 : array_sum($v) / count($v) / 1000;

        return sprintf('%.1f s / %.1f s', $mean($p50), $mean($p95));
    }

    /**
     * @param  list<int>  $values
     */
    private static function range(array $values): string
    {
        if ($values === [] || min($values) === max($values)) {
            return '';
        }

        return sprintf(' [%d–%d]', min($values), max($values));
    }

    private static function number(float $value): string
    {
        return fmod($value, 1.0) === 0.0 ? (string) (int) $value : number_format($value, 1);
    }
}
