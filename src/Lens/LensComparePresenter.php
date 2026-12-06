<?php

declare(strict_types=1);

namespace LaraDumps\LaraDumps\Lens;

/**
 * @phpstan-import-type Diff from LensCompare
 */
final class LensComparePresenter
{
    public static function gitLabel(mixed $git): string
    {
        if (! is_array($git)) {
            return 'no git';
        }

        $commit = is_string($git['commit'] ?? null) ? ' @ '.substr($git['commit'], 0, 7) : '';

        return (is_string($git['branch'] ?? null) ? $git['branch'] : 'detached').$commit;
    }

    /** @param array<string, mixed> $row */
    public static function formatExplainRow(array $row): string
    {
        $keep = array_intersect_key($row, array_flip(['select_type', 'table', 'type', 'key', 'rows', 'filtered', 'Extra', 'detail']));

        return implode(', ', array_map(fn (int|string $k, mixed $v): string => $k.'='.(is_scalar($v) ? (string) $v : 'NULL'), array_keys($keep), $keep));
    }

    /** @param array<string, mixed> $index */
    public static function formatIndex(array $index): string
    {
        $name = is_string($index['name'] ?? null) ? $index['name'] : '?';
        $cols = is_array($index['columns'] ?? null) ? array_filter($index['columns'], is_string(...)) : [];

        return $name.'('.implode(', ', $cols).')';
    }

    /** @param Diff $d */
    public static function describe(array $d): string
    {
        $before = $d['before'] !== null ? '×'.$d['before']['count'].' ('.self::ms($d['before']['ms']).')' : 'none';
        $after = $d['after'] !== null ? '×'.$d['after']['count'].' ('.self::ms($d['after']['ms']).')' : 'none';

        if (self::isNewNPlusOne($d)) {
            return "New N+1: {$after}, was {$before}";
        }

        return match ($d['kind']) {
            'added' => "New query: {$after}",
            'more' => "Runs more often: {$before} → {$after}",
            'slower' => 'Slower: '.self::ms($d['before']['ms'] ?? 0).' → '.self::ms($d['after']['ms'] ?? 0),
            'removed' => "Gone: was {$before}",
            'fewer' => "Runs less often: {$before} → {$after}",
            default => "Same: {$after}",
        };
    }

    /** @param Diff $d */
    public static function isNewNPlusOne(array $d): bool
    {
        return $d['after'] !== null && $d['after']['n_plus_one'] && ! ($d['before']['n_plus_one'] ?? false);
    }

    /** @param Diff $d */
    public static function hint(array $d): string
    {
        if (self::isNewNPlusOne($d)) {
            $table = preg_match('/\bfrom\s+[`"\[]?([A-Za-z0-9_]+)/i', $d['sql'], $m) === 1 ? " for `{$m[1]}`" : '';

            return "Hint (not binding): load the relation once, e.g. eager load it with `->with(...)`{$table}.";
        }

        return $d['kind'] === 'slower' ? 'Hint (not binding): check the plan above; a full scan (type=ALL, key=NULL) usually needs an index or a sargable condition.' : '';
    }

    /** @param array{file: string, line: int, start: int, code: string} $snippet */
    public static function numbered(array $snippet): string
    {
        $lines = explode("\n", $snippet['code']);

        return implode("\n", array_map(fn (string $line, int $i): string => str_pad((string) ($snippet['start'] + $i), 4, ' ', STR_PAD_LEFT).($snippet['line'] === $snippet['start'] + $i ? ' > ' : '   ').$line, $lines, array_keys($lines)));
    }

    public static function signed(int $n): string
    {
        return ($n > 0 ? '+' : ($n < 0 ? '−' : '')).abs($n);
    }

    public static function int(mixed $value): int
    {
        return (int) LensInspector::number($value);
    }

    public static function ms(mixed $value): string
    {
        return round(LensInspector::number($value), 1).' ms';
    }

    public static function mb(mixed $value): string
    {
        return number_format(LensInspector::number($value) / 1048576, 1).' MB';
    }
}
