<?php

declare(strict_types=1);

namespace LaraDumps\LaraDumps\Lens;

/**
 * @phpstan-type Shape array{sql: string, count: int, ms: float, n_plus_one: bool, file: ?string, line: ?int, payload: ?string}
 * @phpstan-type Diff array{sql: string, kind: string, before: ?Shape, after: ?Shape}
 * @phpstan-type Comparison array{baseline: array<mixed>, run: array<mixed>, cold: bool, show_time: bool, verdict: string, queries: int, n_plus_one: int, new_n_plus_one: list<Diff>, shapes: list<Diff>}
 */
final class LensCompare
{
    private const array ORDER = ['added', 'more', 'slower', 'removed', 'fewer', 'same'];

    public static function timeMoved(float $before, float $after): bool
    {
        return abs($after - $before) >= 10 && abs($after - $before) >= $before * 0.2;
    }

    /**
     * @param  array<mixed>  $baseline
     * @param  array<mixed>  $run
     * @return Comparison
     */
    public static function compare(array $baseline, array $run): array
    {
        $cold = ($run['cold'] ?? false) === true || ($baseline['cold'] ?? false) === true;
        $duration = [LensInspector::number($baseline['duration_ms'] ?? 0), LensInspector::number($run['duration_ms'] ?? 0)];
        $showTime = ! $cold && self::timeMoved(...$duration);

        $before = self::merge(is_array($baseline['shapes'] ?? null) ? $baseline['shapes'] : []);
        $after = self::merge(is_array($run['shapes'] ?? null) ? $run['shapes'] : []);
        $diffs = self::diffShapes($before, $after, $cold);

        $queries = (int) (LensInspector::number($run['queries'] ?? 0) - LensInspector::number($baseline['queries'] ?? 0));
        $nPlusOne = (int) (LensInspector::number($run['n_plus_one'] ?? 0) - LensInspector::number($baseline['n_plus_one'] ?? 0));
        $newNPlusOne = array_values(array_filter($diffs, fn (array $d): bool => $d['after'] !== null && $d['after']['n_plus_one'] && ! ($d['before']['n_plus_one'] ?? false) && $d['after']['count'] > ($d['before']['count'] ?? 0)));

        return [
            'baseline' => $baseline,
            'run' => $run,
            'cold' => $cold,
            'show_time' => $showTime,
            'verdict' => self::verdict($baseline, $run, $queries, $nPlusOne, $newNPlusOne, $showTime, $duration),
            'queries' => $queries,
            'n_plus_one' => $nPlusOne,
            'new_n_plus_one' => $newNPlusOne,
            'shapes' => $diffs,
        ];
    }

    /**
     * @param  Comparison  $cmp
     * @param  array<mixed>  $record
     */
    public static function markdown(array $cmp, array $record): string
    {
        return LensCompareMarkdown::render($cmp, $record);
    }

    /**
     * @param  array<mixed>  $query
     * @return list<string>
     */
    public static function plan(array $query): array
    {
        return LensCompareMarkdown::plan($query);
    }

    public static function gitLabel(mixed $git): string
    {
        return LensCompareMarkdown::gitLabel($git);
    }

    /**
     * @param  array<string, Shape>  $before
     * @param  array<string, Shape>  $after
     * @return list<Diff>
     */
    private static function diffShapes(array $before, array $after, bool $cold): array
    {
        $diffs = [];

        foreach ($after as $sql => $shape) {
            $prev = $before[$sql] ?? null;
            unset($before[$sql]);
            $diffs[] = ['sql' => $sql, 'kind' => self::classifyShapeDiff($prev, $shape, $cold), 'before' => $prev, 'after' => $shape];
        }

        foreach ($before as $sql => $prev) {
            $diffs[] = ['sql' => $sql, 'kind' => 'removed', 'before' => $prev, 'after' => null];
        }

        usort($diffs, fn (array $a, array $b): int => array_search($a['kind'], self::ORDER, true) <=> array_search($b['kind'], self::ORDER, true));

        return $diffs;
    }

    /**
     * @param  ?Shape  $prev
     * @param  Shape  $shape
     */
    private static function classifyShapeDiff(?array $prev, array $shape, bool $cold): string
    {
        return match (true) {
            $prev === null => 'added',
            $shape['count'] > $prev['count'] => 'more',
            $shape['count'] < $prev['count'] => 'fewer',
            ! $cold && $shape['ms'] >= $prev['ms'] * 1.5 && self::timeMoved($prev['ms'], $shape['ms']) => 'slower',
            default => 'same',
        };
    }

    /**
     * @param  array<mixed>  $baseline
     * @param  array<mixed>  $run
     * @param  list<Diff>  $newNPlusOne
     * @param  array{0: float, 1: float}  $duration
     */
    private static function verdict(
        array $baseline,
        array $run,
        int $queries,
        int $nPlusOne,
        array $newNPlusOne,
        bool $showTime,
        array $duration,
    ): string {
        $status = [(int) LensInspector::number($baseline['status'] ?? 0), (int) LensInspector::number($run['status'] ?? 0)];
        $worse = $queries > 0 || $nPlusOne > 0 || $newNPlusOne !== [] || ($status[1] >= 400 && $status[0] < 400) || ($showTime && $duration[1] > $duration[0]);
        $better = $queries < 0 || $nPlusOne < 0 || ($showTime && $duration[1] < $duration[0]);

        return $worse ? 'worse' : ($better ? 'better' : 'same');
    }

    /**
     * @param  array<mixed>  $shapes
     * @return array<string, Shape>
     */
    private static function merge(array $shapes): array
    {
        $merged = [];
        foreach ($shapes as $shape) {
            self::accumulateShape($merged, $shape);
        }

        return $merged;
    }

    /** @param array<string, Shape> $merged */
    private static function accumulateShape(array &$merged, mixed $shape): void
    {
        if (! is_array($shape) || ! is_string($shape['sql'] ?? null)) {
            return;
        }

        $sql = LensBaselines::normalize($shape['sql']);
        $merged[$sql] ??= [
            'sql' => $sql,
            'count' => 0,
            'ms' => 0.0,
            'n_plus_one' => false,
            'file' => is_string($shape['file'] ?? null) ? $shape['file'] : null,
            'line' => is_int($shape['line'] ?? null) ? $shape['line'] : null,
            'payload' => is_string($shape['payload'] ?? null) ? $shape['payload'] : null,
        ];
        $merged[$sql]['count'] += (int) LensInspector::number($shape['count'] ?? 0);
        $merged[$sql]['ms'] = round($merged[$sql]['ms'] + LensInspector::number($shape['ms'] ?? 0), 2);
        $merged[$sql]['n_plus_one'] = $merged[$sql]['n_plus_one'] || ($shape['n_plus_one'] ?? false) === true;
    }
}
