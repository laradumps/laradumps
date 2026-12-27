<?php

declare(strict_types=1);

namespace LaraDumps\LaraDumps\Lens;

use LaraDumps\LaraDumpsCore\Actions\Redact;

/**
 * @phpstan-import-type WatchRow from LensWatchFeed
 */
final class LensWatchRows
{
    private const int QUERY_REQUESTS = 20;

    private const int TOP_SHAPES = 3;

    /**
     * @param  array<string, mixed>  $record
     * @param  list<string>  $problems
     * @return list<string>
     */
    public static function requestDetail(array $record, array $problems): array
    {
        $snapshot = LensBaselines::snapshot($record);
        $shapes = self::sortedShapes($record);
        $id = LensContext::text($record['id'] ?? null);

        $lines = [
            trim(LensContext::text($record['method'] ?? null).' '.LensContext::text($record['path'] ?? null)),
            'id '.$id.' · '.date('Y-m-d H:i:s', (int) LensInspector::number($record['started_at'] ?? 0)),
            LensContext::text($record['action'] ?? $record['route'] ?? null),
            sprintf('%s · %s ms · %d queries in %d shapes', LensContext::text($snapshot['status']), LensWatchFeed::ms($snapshot['duration_ms']), (int) LensInspector::number($snapshot['queries']), count($shapes)),
            ...($problems === [] ? [] : ['Problems: '.implode(', ', $problems)]),
            '',
        ];

        foreach (array_slice($shapes, 0, self::TOP_SHAPES) as $shape) {
            $lines[] = "×{$shape['count']}  {$shape['ms']} ms".($shape['n_plus_one'] ? '  N+1' : '');
            $lines[] = '  '.$shape['sql'];
            $lines[] = '  '.self::where($shape['file'], $shape['line']);
        }

        return [...$lines, '', 'Enter: its queries · c: copy lens:context '.$id];
    }

    /**
     * Query shapes of one request, or of the latest requests added up.
     *
     * @param  list<array<string, mixed>>  $records
     * @return list<WatchRow>
     */
    public static function queries(array $records, ?string $of): array
    {
        $picked = $of === null
            ? array_slice($records, 0, self::QUERY_REQUESTS)
            : array_values(array_filter($records, static fn (array $record): bool => ($record['id'] ?? null) === $of));

        $merged = [];
        foreach ($picked as $record) {
            foreach (self::sortedShapes($record) as $shape) {
                $merged[$shape['sql']] = self::mergeShape($merged[$shape['sql']] ?? null, $shape, $record);
            }
        }

        usort($merged, static fn (array $a, array $b): int => [$b['count'], $b['ms']] <=> [$a['count'], $a['ms']]);

        return array_map(self::queryRow(...), array_slice($merged, 0, LensWatchFeed::MAX_ROWS));
    }

    /**
     * Jobs the requests dispatched, from their job files, with backend jobs merged in by job id.
     *
     * @param  list<array<string, mixed>>  $records
     * @return list<WatchRow>
     */
    public static function jobs(array $records): array
    {
        $jobs = [];

        $files = glob(LensStore::directory().DIRECTORY_SEPARATOR.'job-*.jsonl');
        foreach (is_array($files) ? $files : [] as $file) {
            $parent = substr(basename($file, '.jsonl'), 4);
            foreach (LensStore::jobUpdates([$parent])[$parent] ?? [] as $update) {
                $key = LensContext::text($update['job_id'] ?? null);
                $jobs[$key] = LensWatchJob::fromUpdate($jobs[$key] ?? LensWatchJob::empty($parent), $update);
            }
        }

        foreach ($records as $record) {
            if (($record['kind'] ?? null) === 'job') {
                $key = LensContext::text($record['job_id'] ?? null);
                $jobs[$key] = LensWatchJob::fromRecord($jobs[$key] ?? LensWatchJob::empty(LensContext::text($record['parent'] ?? null)), $record);
            }
        }

        usort($jobs, static fn (array $a, array $b): int => $b['at'] <=> $a['at']);

        return array_map(LensWatchJob::row(...), array_slice($jobs, 0, LensWatchFeed::MAX_ROWS));
    }

    /**
     * @param  list<array<string, mixed>>  $records
     * @return list<WatchRow>
     */
    public static function dumps(array $records): array
    {
        $rows = [];

        foreach ($records as $record) {
            $rows = [...$rows, ...self::dumpRows($record)];

            if (count($rows) >= LensWatchFeed::MAX_ROWS) {
                break;
            }
        }

        return array_slice($rows, 0, LensWatchFeed::MAX_ROWS);
    }

    public static function where(?string $file, ?int $line): string
    {
        return $file === null ? '(past the cap: counted, not kept)' : LensInspector::relative($file).':'.$line;
    }

    /**
     * @param  array<string, mixed>  $record
     * @return list<array{sql: string, count: int, ms: float, n_plus_one: bool, file: ?string, line: ?int, payload: ?string}>
     */
    private static function sortedShapes(array $record): array
    {
        $shapes = LensBaselines::snapshot($record)['shapes'];
        $shapes = is_array($shapes) ? array_values(array_filter($shapes, is_array(...))) : [];
        /** @var list<array{sql: string, count: int, ms: float, n_plus_one: bool, file: ?string, line: ?int, payload: ?string}> $shapes */
        usort($shapes, static fn (array $a, array $b): int => [$b['count'], $b['ms']] <=> [$a['count'], $a['ms']]);

        return $shapes;
    }

    /**
     * @param  null|array{sql: string, count: int, ms: float, n_plus_one: bool, file: ?string, line: ?int, request: string, path: string}  $current
     * @param  array{sql: string, count: int, ms: float, n_plus_one: bool, file: ?string, line: ?int, payload: ?string}  $shape
     * @param  array<string, mixed>  $record
     * @return array{sql: string, count: int, ms: float, n_plus_one: bool, file: ?string, line: ?int, request: string, path: string}
     */
    private static function mergeShape(?array $current, array $shape, array $record): array
    {
        return [
            'sql' => $shape['sql'],
            'count' => ($current['count'] ?? 0) + $shape['count'],
            'ms' => round(($current['ms'] ?? 0.0) + $shape['ms'], 2),
            'n_plus_one' => ($current['n_plus_one'] ?? false) || $shape['n_plus_one'],
            'file' => $current['file'] ?? $shape['file'],
            'line' => $current['line'] ?? $shape['line'],
            'request' => $current['request'] ?? LensContext::text($record['id'] ?? null),
            'path' => $current['path'] ?? trim(LensContext::text($record['method'] ?? null).' '.LensContext::text($record['path'] ?? null)),
        ];
    }

    /**
     * @param  array{sql: string, count: int, ms: float, n_plus_one: bool, file: ?string, line: ?int, request: string, path: string}  $shape
     * @return WatchRow
     */
    private static function queryRow(array $shape): array
    {
        $where = self::where($shape['file'], $shape['line']);

        return [
            'id' => $shape['request'],
            'at' => 0.0,
            'cells' => [(string) $shape['count'], (string) $shape['ms'], $shape['sql'], $where],
            'problem' => $shape['n_plus_one'],
            'detail' => [
                "×{$shape['count']} · {$shape['ms']} ms".($shape['n_plus_one'] ? ' · N+1 (same SQL, different values)' : ''),
                '',
                $shape['sql'],
                '',
                'Runs from '.$where,
                'Latest in '.$shape['path'].' · id '.$shape['request'],
                '',
                'c: copy lens:context '.$shape['request'],
            ],
        ];
    }

    /**
     * The dump-like payloads of one record, newest first.
     *
     * @param  array<string, mixed>  $record
     * @return list<WatchRow>
     */
    private static function dumpRows(array $record): array
    {
        $rows = [];
        $payloads = is_array($record['payloads'] ?? null) ? $record['payloads'] : [];

        foreach (array_reverse($payloads) as $payload) {
            if (is_array($payload) && ($payload['type'] ?? null) !== 'livewire_state' && Lens::tabOf($payload['type'] ?? null) === 'dumps') {
                $rows[] = self::dumpRow($record, $payload);
            }
        }

        return $rows;
    }

    /**
     * @param  array<string, mixed>  $record
     * @param  array<mixed>  $payload
     * @return WatchRow
     */
    private static function dumpRow(array $record, array $payload): array
    {
        $body = is_array($payload['body'] ?? null) ? $payload['body'] : [];
        $redacted = Redact::apply($payload)['value'];
        $text = match ($payload['type'] ?? null) {
            'dump' => LensContextValue::render(Redact::apply($body['dump'] ?? null)['value']),
            'trace' => 'trace: '.implode(', ', LensContextBlock::calls($payload)),
            default => LensContext::json($body),
        };
        $src = is_array($payload['src'] ?? null) ? $payload['src'] : [];
        $file = LensContext::text($src['file'] ?? null);
        $id = LensContext::text($record['id'] ?? null);

        return [
            'id' => $id,
            'at' => LensInspector::number($record['started_at'] ?? 0),
            'cells' => [
                LensWatchFeed::time($record['started_at'] ?? 0),
                str_replace(["\r", "\n"], ' ', $text),
                $file === '' ? '' : LensInspector::relative($file).':'.LensContext::text($src['line'] ?? null),
            ],
            'problem' => false,
            'detail' => [
                ...explode("\n", rtrim(LensContextBlock::render(is_array($redacted) ? $redacted : [], false))),
                'In '.trim(LensContext::text($record['method'] ?? null).' '.LensContext::text($record['path'] ?? null)).' · id '.$id,
                '',
                'c: copy lens:context '.$id,
            ],
        ];
    }
}
