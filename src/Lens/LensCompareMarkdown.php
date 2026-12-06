<?php

declare(strict_types=1);

namespace LaraDumps\LaraDumps\Lens;

/**
 * @phpstan-import-type Shape from LensCompare
 * @phpstan-import-type Diff from LensCompare
 * @phpstan-import-type Comparison from LensCompare
 */
final class LensCompareMarkdown
{
    /**
     * @param  Comparison  $cmp
     * @param  array<mixed>  $record
     */
    public static function render(array $cmp, array $record): string
    {
        $baseline = $cmp['baseline'];
        $name = is_string($baseline['name'] ?? null) ? $baseline['name'] : 'baseline';
        $key = is_string($baseline['key'] ?? null) ? $baseline['key'] : '';

        $out = [
            ...self::headerLines($cmp),
            ...self::metricsTable($cmp, $name),
            ...self::shapeSections($cmp, $record),
            ...self::footerLines($cmp, $record, $key, $name),
        ];

        return implode("\n", $out)."\n";
    }

    /**
     * @param  array<mixed>  $query
     * @return list<string>
     */
    public static function plan(array $query): array
    {
        $explain = LensInspector::explainRows($query);
        $lines = [];

        if (isset($explain['error'])) {
            $lines[] = 'EXPLAIN failed: '.$explain['error'];
        } elseif (($explain['rows'] ?? []) !== []) {
            $lines[] = 'EXPLAIN: '.implode(' | ', array_map(LensComparePresenter::formatExplainRow(...), $explain['rows']));
        }

        $indexes = LensInspector::indexes($query);
        if (isset($indexes['table'], $indexes['indexes'])) {
            $list = array_map(LensComparePresenter::formatIndex(...), $indexes['indexes']);
            $lines[] = "Indexes on `{$indexes['table']}`: ".($list === [] ? 'none' : implode(', ', $list));
        }

        return $lines;
    }

    public static function gitLabel(mixed $git): string
    {
        return LensComparePresenter::gitLabel($git);
    }

    /**
     * @param  Comparison  $cmp
     * @return list<string>
     */
    private static function headerLines(array $cmp): array
    {
        $baseline = $cmp['baseline'];
        $run = $cmp['run'];
        $key = is_string($baseline['key'] ?? null) ? $baseline['key'] : '';
        $name = is_string($baseline['name'] ?? null) ? $baseline['name'] : 'baseline';
        $verdict = ['worse' => 'regressed', 'better' => 'improved'][$cmp['verdict']] ?? 'unchanged';

        $out = ["# Lens: {$key} {$verdict} vs {$name}", ''];
        $out[] = "**Route:** {$key}".(is_string($run['action'] ?? null) ? " → {$run['action']}" : '');
        $out[] = '**Compared:** '.self::gitLabel($baseline['git'] ?? null).' → '.self::gitLabel($run['git'] ?? null)
            .($cmp['cold'] ? ' (time skipped: first run after a commit change)' : ' (warm runs)');

        $changedLine = self::changedFilesLine($baseline['git'] ?? null);
        if ($changedLine !== null) {
            $out[] = $changedLine;
        }

        return $out;
    }

    private static function changedFilesLine(mixed $git): ?string
    {
        $commit = is_array($git) && is_string($git['commit'] ?? null) ? $git['commit'] : '';
        $files = preg_match('/^[0-9a-f]{7,40}$/', $commit) === 1 ? LensInspector::changedFiles($commit) : [];
        if ($files === []) {
            return null;
        }

        return '**Changed files since the baseline:** '.implode(', ', array_slice($files, 0, 20))
            .(count($files) > 20 ? ' and '.(count($files) - 20).' more' : '');
    }

    /**
     * @param  Comparison  $cmp
     * @return list<string>
     */
    private static function metricsTable(array $cmp, string $name): array
    {
        $baseline = $cmp['baseline'];
        $run = $cmp['run'];

        $out = [
            '',
            "| | {$name} | this run |",
            '|---|---|---|',
            '| Queries | '.LensComparePresenter::int($baseline['queries'] ?? 0).' | '.LensComparePresenter::int($run['queries'] ?? 0).' ('.LensComparePresenter::signed($cmp['queries']).') |',
            '| N+1 | '.LensComparePresenter::int($baseline['n_plus_one'] ?? 0).' | '.LensComparePresenter::int($run['n_plus_one'] ?? 0).' |',
            '| Status | '.LensComparePresenter::int($baseline['status'] ?? 0).' | '.LensComparePresenter::int($run['status'] ?? 0).' |',
        ];

        if ($cmp['show_time']) {
            $out[] = '| Duration | '.LensComparePresenter::ms($baseline['duration_ms'] ?? 0).' | '.LensComparePresenter::ms($run['duration_ms'] ?? 0).' |';
            $out[] = '| Query time | '.LensComparePresenter::ms($baseline['query_ms'] ?? 0).' | '.LensComparePresenter::ms($run['query_ms'] ?? 0).' |';
            $out[] = '| Memory peak | '.LensComparePresenter::mb($baseline['memory'] ?? 0).' | '.LensComparePresenter::mb($run['memory'] ?? 0).' |';
        }

        $out[] = '';

        return $out;
    }

    /**
     * @param  Comparison  $cmp
     * @param  array<mixed>  $record
     * @return list<string>
     */
    private static function shapeSections(array $cmp, array $record): array
    {
        $changed = array_values(array_filter($cmp['shapes'], fn (array $d): bool => $d['kind'] !== 'same'));
        $listed = $cmp['verdict'] === 'better'
            ? $changed
            : array_values(array_filter($changed, fn (array $d): bool => in_array($d['kind'], ['added', 'more', 'slower'], true)));

        if ($listed === []) {
            return ['No query changed shape or count.', ''];
        }

        $out = [];
        foreach ($listed as $i => $d) {
            $out = [...$out, ...self::formatDiffBlock($i + 1, $d, $record)];
        }

        return $out;
    }

    /**
     * @param  Diff  $d
     * @param  array<mixed>  $record
     * @return list<string>
     */
    private static function formatDiffBlock(int $index, array $d, array $record): array
    {
        $shape = $d['after'] ?? $d['before'];
        $out = [
            "## {$index}. ".LensComparePresenter::describe($d),
            "```sql\n{$d['sql']}\n```",
            ...self::sourceBlock($shape),
            ...self::planBlock($d, $shape, $record),
        ];

        $hint = LensComparePresenter::hint($d);
        if ($hint !== '') {
            $out[] = $hint;
        }

        $out[] = '';

        return $out;
    }

    /**
     * @param  ?Shape  $shape
     * @return list<string>
     */
    private static function sourceBlock(?array $shape): array
    {
        if ($shape === null) {
            return [];
        }

        $snippet = LensInspector::snippet($shape['file'], $shape['line']);
        if ($snippet !== null) {
            return [
                "Runs from {$snippet['file']}:{$snippet['line']}:",
                '```'.(str_ends_with($snippet['file'], '.blade.php') ? 'blade' : 'php')."\n".LensComparePresenter::numbered($snippet)."\n```",
            ];
        }

        return $shape['file'] !== null
            ? ['Runs from '.LensInspector::relative($shape['file']).':'.$shape['line']]
            : [];
    }

    /**
     * @param  Diff  $d
     * @param  ?Shape  $shape
     * @param  array<mixed>  $record
     * @return list<string>
     */
    private static function planBlock(array $d, ?array $shape, array $record): array
    {
        if ($d['kind'] !== 'slower' || $shape === null || $shape['payload'] === null) {
            return [];
        }

        $query = LensInspector::queryBody($record, $shape['payload']);

        return $query !== null ? self::plan($query) : [];
    }

    /**
     * @param  Comparison  $cmp
     * @param  array<mixed>  $record
     * @return list<string>
     */
    private static function footerLines(array $cmp, array $record, string $key, string $name): array
    {
        $out = [];

        if ($cmp['verdict'] === 'worse') {
            $limit = LensComparePresenter::int($cmp['baseline']['queries'] ?? 0);
            $out[] = '## Done when';
            $out[] = "Reload {$key}: at most {$limit} ".($limit === 1 ? 'query' : 'queries').", no new N+1, and Lens shows no regression vs {$name}.";
            $out[] = 'Do not change what the page displays.';
            $out[] = '';
        }

        $id = is_string($record['id'] ?? null) ? $record['id'] : 'latest';
        $out[] = '## Get more data';
        $out[] = 'Use these commands, not other debug tools: they read what Lens recorded for this run (with Sail, `vendor/bin/sail artisan`).';
        $out[] = "- `php artisan lens:queries {$id}`: every query of this run grouped by SQL shape, with source";
        $out[] = "- `php artisan lens:queries {$id} --shape=N --explain`: one shape with its code, trace, EXPLAIN and the table's indexes";
        $out[] = "- `php artisan lens:compare \"{$key}\"`: this comparison again after a fix (reload the page first)";
        $out[] = 'Runs are kept 10 minutes after the page was last used; the baseline stays.';

        return $out;
    }
}
