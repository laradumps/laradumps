<?php

declare(strict_types=1);

namespace LaraDumps\LaraDumps\Lens;

final class LensJobStore
{
    /**
     * @param  array{job_id: ?string, status: string, at: float, exception: string, record_id?: string}  $update
     * @param  null|array<string, mixed>  $record
     */
    public static function appendJob(string $requestId, array $update, ?array $record = null): void
    {
        if (preg_match('/^[a-f0-9]{16}$/', $requestId) !== 1) {
            return;
        }

        try {
            $file = LensStore::directory().DIRECTORY_SEPARATOR.'job-'.$requestId.'.jsonl';
            $content = @file_get_contents($file);
            if (is_string($content) && (substr_count($content, "\n") >= LensStore::MAX_JOB_LINES || strlen($content) >= LensStore::MAX_PAGE_BYTES)) {
                return;
            }

            $line = self::encodeJobLine($update, $record);
            if ($line !== null) {
                @file_put_contents($file, $line."\n", FILE_APPEND | LOCK_EX);
            }
        } catch (\Throwable) {
        }
    }

    /**
     * @param  list<string>  $requestIds
     * @return array<string, list<array<mixed>>>
     */
    public static function jobUpdates(array $requestIds): array
    {
        $updates = [];

        foreach (array_slice(array_unique($requestIds), 0, LensStore::MAX_RECORDS_PER_PAGE) as $requestId) {
            if (preg_match('/^[a-f0-9]{16}$/', $requestId) !== 1) {
                continue;
            }

            $lines = @file(LensStore::directory().DIRECTORY_SEPARATOR.'job-'.$requestId.'.jsonl', FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
            if (! is_array($lines)) {
                continue;
            }

            $updates[$requestId] = array_values(array_filter(array_map(fn (string $line): mixed => json_decode($line, true), $lines), is_array(...)));
        }

        return $updates;
    }

    /** @return list<array<string, mixed>> */
    public static function jobRecords(string $page): array
    {
        $ids = array_values(array_filter(array_map(fn (array $record) => $record['id'] ?? null, LensStore::get($page)['requests'] ?? []), is_string(...)));
        $records = [];

        for ($depth = 0; $depth < 3 && $ids !== []; $depth++) {
            [$found, $ids] = self::collectJobDepth($ids);
            array_push($records, ...$found);
        }

        return $records;
    }

    /**
     * @param  array{job_id: ?string, status: string, at: float, exception: string, record_id?: string}  $update
     * @param  null|array<string, mixed>  $record
     */
    private static function encodeJobLine(array $update, ?array $record): ?string
    {
        $line = json_encode($update, JSON_INVALID_UTF8_SUBSTITUTE | JSON_PARTIAL_OUTPUT_ON_ERROR);
        $encodedRecord = $record !== null ? LensStore::encode($record) : null;

        if ($line === false) {
            return null;
        }

        return $encodedRecord !== null ? substr($line, 0, -1).',"record":'.$encodedRecord.'}' : $line;
    }

    /**
     * @param  list<string>  $ids
     * @return array{0: list<array<string, mixed>>, 1: list<string>}
     */
    private static function collectJobDepth(array $ids): array
    {
        $found = [];
        $next = [];

        foreach (self::jobUpdates($ids) as $lines) {
            self::appendDepthLines($lines, $found, $next);
        }

        return [$found, $next];
    }

    /**
     * @param  list<array<mixed>>  $lines
     * @param  list<array<string, mixed>>  $found
     * @param  list<string>  $next
     */
    private static function appendDepthLines(array $lines, array &$found, array &$next): void
    {
        foreach ($lines as $line) {
            $record = $line['record'] ?? null;
            $id = is_array($record) ? ($record['id'] ?? null) : null;
            if (is_array($record) && is_string($id)) {
                /** @var array<string, mixed> $record */
                $found[] = $record;
                $next[] = $id;
            }
        }
    }
}
