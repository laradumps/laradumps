<?php

declare(strict_types=1);

namespace LaraDumps\LaraDumps\Lens;

use Symfony\Component\Console\Formatter\OutputFormatter;

/**
 * What lens:watch shows: one list per tab, newest first, read from the Lens store.
 *
 * @phpstan-type WatchRow array{id: string, at: float, cells: list<string>, problem: bool, detail: list<string>}
 * @phpstan-type WatchSnapshot array{requests: list<WatchRow>, queries: list<WatchRow>, jobs: list<WatchRow>, dumps: list<WatchRow>}
 */
final class LensWatchFeed
{
    public const int MAX_ROWS = 200;

    public const array TABS = ['requests' => 'Requests', 'queries' => 'Queries', 'jobs' => 'Jobs', 'dumps' => 'Dumps'];

    public const array COLUMNS = [
        'requests' => ['TIME', 'ROUTE', 'STATUS', 'MS', 'Q', 'ALERT'],
        'queries' => ['×', 'MS', 'SQL', 'WHERE'],
        'jobs' => ['TIME', 'JOB', 'STATUS', 'MS', 'FROM'],
        'dumps' => ['TIME', 'VALUE', 'WHERE'],
    ];

    public static function changed(string &$signature): bool
    {
        clearstatcache();
        $files = glob(LensStore::directory().DIRECTORY_SEPARATOR.'*.jsonl');
        $previous = $signature;
        $signature = implode('|', array_map(
            static fn (string $file): string => basename($file).':'.(int) @filesize($file).':'.(int) @filemtime($file),
            is_array($files) ? $files : [],
        ));

        return $signature !== $previous;
    }

    /** @return WatchSnapshot */
    public static function snapshot(?string $queriesOf = null): array
    {
        $records = LensInspector::records();
        $requests = array_values(array_filter($records, static fn (array $record): bool => ($record['kind'] ?? null) !== 'job'));

        return [
            'requests' => array_map(self::requestRow(...), array_slice($requests, 0, self::MAX_ROWS)),
            'queries' => LensWatchRows::queries($requests, $queriesOf),
            'jobs' => LensWatchRows::jobs($records),
            'dumps' => LensWatchRows::dumps($records),
        ];
    }

    /**
     * The lines lens:watch prints inside php artisan dev, oldest first, for records it has not printed yet.
     *
     * @param  array<string, true>  $seen
     * @return list<string>
     */
    public static function fresh(array &$seen, int $backlog = 5): array
    {
        $records = LensInspector::records();
        $first = $seen === [];
        $lines = [];

        foreach ($records as $i => $record) {
            $id = LensContext::text($record['id'] ?? null);
            if ($id === '' || isset($seen[$id])) {
                continue;
            }

            if (! $first || $i < $backlog) {
                $lines[] = self::line($record);
            }
        }

        $seen = array_fill_keys(array_values(array_filter(array_map(static fn (array $record): string => LensContext::text($record['id'] ?? null), $records), static fn (string $id): bool => $id !== '')), true) + ['' => true];

        return array_reverse($lines);
    }

    /**
     * One line for the php artisan dev tab, with console tags; recorded text is escaped.
     *
     * @param  array<string, mixed>  $record
     */
    public static function line(array $record): string
    {
        $snapshot = LensBaselines::snapshot($record);
        $problems = self::problems($record);

        $line = OutputFormatter::escape(LensWatchFrame::clean(sprintf(
            '%s  %s %s  %s  %s ms  %d q',
            self::time($record['started_at'] ?? 0, true),
            LensContext::text($record['method'] ?? null),
            mb_strimwidth(LensContext::text($record['path'] ?? null), 0, 80, '…'),
            LensContext::text($snapshot['status']),
            self::ms($snapshot['duration_ms']),
            (int) LensInspector::number($snapshot['queries']),
        )));

        if ($problems === []) {
            return $line;
        }

        return $line.'  <fg=yellow>'.implode(', ', $problems).'</>  → php artisan lens:context '.OutputFormatter::escape(LensWatchFrame::clean(LensContext::text($record['id'] ?? null)));
    }

    /**
     * The checks of lens:requests --issues as short labels, where only a 5xx counts as an error status.
     *
     * @param  array<string, mixed>  $record
     * @return list<string>
     */
    public static function problems(array $record): array
    {
        $summary = is_array($record['summary'] ?? null) ? $record['summary'] : [];
        $snapshot = LensBaselines::snapshot($record);
        $nPlusOne = (int) LensInspector::number($snapshot['n_plus_one']);
        $status = (int) LensInspector::number($snapshot['status']);
        $ms = LensInspector::number($snapshot['duration_ms']);
        $failed = (int) LensInspector::number($summary['failed'] ?? 0);

        return array_values(array_filter([
            $nPlusOne > 0 ? "N+1 ×{$nPlusOne}" : '',
            $failed > 0 ? "{$failed} failed ".($failed === 1 ? 'query' : 'queries') : '',
            $status >= 500 ? "status {$status}" : '',
            (int) LensInspector::number($snapshot['queries']) >= 50 ? '50+ queries' : '',
            $ms >= 1000 ? round($ms / 1000, 1).' s' : '',
        ], static fn (string $label): bool => $label !== ''));
    }

    public static function time(mixed $at, bool $withTime = false): string
    {
        $at = (int) LensInspector::number($at);

        if (date('Y-m-d', $at) === date('Y-m-d')) {
            return date('H:i:s', $at);
        }

        return date($withTime ? 'M j H:i:s' : 'M j', $at);
    }

    public static function ms(mixed $value): string
    {
        $ms = LensInspector::number($value);

        return $ms >= 100 ? (string) (int) round($ms) : (string) round($ms, 1);
    }

    /**
     * @param  array<string, mixed>  $record
     * @return WatchRow
     */
    private static function requestRow(array $record): array
    {
        $snapshot = LensBaselines::snapshot($record);
        $problems = self::problems($record);

        return [
            'id' => LensContext::text($record['id'] ?? null),
            'at' => LensInspector::number($record['started_at'] ?? 0),
            'cells' => [
                self::time($record['started_at'] ?? 0),
                trim(LensContext::text($record['method'] ?? null).' '.LensContext::text($record['path'] ?? null)),
                LensContext::text($snapshot['status']),
                self::ms($snapshot['duration_ms']),
                (string) (int) LensInspector::number($snapshot['queries']),
                implode(', ', array_filter($problems, static fn (string $label): bool => ! str_starts_with($label, 'status '))),
            ],
            'problem' => $problems !== [],
            'detail' => LensWatchRows::requestDetail($record, $problems),
        ];
    }
}
