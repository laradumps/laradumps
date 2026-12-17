<?php

declare(strict_types=1);

namespace LaraDumps\LaraDumps\Lens;

/**
 * One queued job in lens:watch, put together from its status lines and its record.
 *
 * @phpstan-import-type WatchRow from LensWatchFeed
 *
 * @phpstan-type WatchJob array{parent: string, name: string, status: string, at: float, ms: string, exception: string, record: string, queue: string, backend: bool}
 */
final class LensWatchJob
{
    /** @return WatchJob */
    public static function empty(string $parent): array
    {
        return ['parent' => $parent, 'name' => 'Job', 'status' => 'Queued', 'at' => 0.0, 'ms' => '', 'exception' => '', 'record' => '', 'queue' => '', 'backend' => false];
    }

    /**
     * @param  WatchJob  $job
     * @param  array<mixed>  $update
     * @return WatchJob
     */
    public static function fromUpdate(array $job, array $update): array
    {
        $record = is_array($update['record'] ?? null) ? $update['record'] : null;
        $job = [
            'status' => LensContext::text($update['status'] ?? null) === '' ? $job['status'] : LensContext::text($update['status'] ?? null),
            'at' => max($job['at'], LensInspector::number($update['at'] ?? 0)),
            'exception' => LensContext::text($update['exception'] ?? null) === '' ? $job['exception'] : LensContext::text($update['exception'] ?? null),
            'record' => LensContext::text($update['record_id'] ?? null) === '' ? $job['record'] : LensContext::text($update['record_id'] ?? null),
        ] + $job;

        return $record === null ? $job : self::fromRecord($job, $record);
    }

    /**
     * @param  WatchJob  $job
     * @param  array<mixed>  $record
     * @return WatchJob
     */
    public static function fromRecord(array $job, array $record): array
    {
        return [
            'name' => LensContext::text($record['path'] ?? null) === '' ? $job['name'] : LensContext::text($record['path'] ?? null),
            'queue' => LensContext::text($record['route'] ?? null),
            'ms' => LensWatchFeed::ms($record['duration_ms'] ?? 0),
            'at' => max($job['at'], LensInspector::number($record['started_at'] ?? 0)),
            'record' => LensContext::text($record['id'] ?? null),
            // Only jobs of backend requests keep their record in backend.jsonl, with a summary: lens:context can open those.
            'backend' => $job['backend'] || array_key_exists('summary', $record),
        ] + $job;
    }

    /**
     * @param  WatchJob  $job
     * @return WatchRow
     */
    public static function row(array $job): array
    {
        $id = $job['backend'] && $job['record'] !== '' ? $job['record'] : $job['parent'];

        return [
            'id' => $id,
            'at' => $job['at'],
            'cells' => [
                $job['at'] > 0 ? date('H:i:s', (int) $job['at']) : '',
                $job['name'],
                $job['status'],
                $job['ms'],
                $job['parent'],
            ],
            'problem' => $job['status'] === 'Failed',
            'detail' => [
                $job['name'],
                $job['status'].($job['ms'] === '' ? '' : " · {$job['ms']} ms").($job['queue'] === '' ? '' : " · queue {$job['queue']}"),
                ...($job['exception'] === '' ? [] : ['', $job['exception']]),
                '',
                'Dispatched by request '.$job['parent'],
                '',
                'c: copy lens:context '.$id,
            ],
        ];
    }
}
