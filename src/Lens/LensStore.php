<?php

namespace LaraDumps\LaraDumps\Lens;

use LaraDumps\LaraDumpsCore\Actions\Envelope;
use Random\RandomException;

final class LensStore
{
    public const int MAX_PAYLOAD_BYTES = 262144; // 256 KB

    public const int MAX_PAGE_BYTES = 2097152;

    public const int MAX_RECORDS_PER_PAGE = 100;

    public const int TTL_SECONDS = 600;

    public const int REDIRECT_CARRY_MAX = 5;

    public const int MAX_JOB_LINES = 300;

    public const int REDIRECT_CARRY_SECONDS = 10;

    public const int MAX_BACKEND_RECORDS = 100;

    public const int MAX_BACKEND_BYTES = 8 * 1024 * 1024;

    public const int STORE_MB = 10;

    public const int STORE_MB_MAX = 1024;

    public const int BUDGET_CHECK_SECONDS = 30;

    private static ?string $storageDir = null;

    /** @api */
    public static function setStorageDir(?string $dir): void
    {
        self::$storageDir = $dir;
    }

    public static function directory(): string
    {
        $dir = self::$storageDir ?? storage_path('framework/laradumps/lens');

        if (! is_dir($dir)) {
            @mkdir($dir, 0700, true);
        }

        return $dir;
    }

    public static function filePath(string $page): string
    {
        return self::directory().DIRECTORY_SEPARATOR.$page.'.jsonl';
    }

    public static function open(string $page): bool
    {
        if (preg_match('/^[a-f0-9]{32}$/', $page) !== 1) {
            return false;
        }

        self::cleanupDue();

        return @touch(self::filePath($page));
    }

    /**
     * @param  array<string, mixed>  $record
     */
    public static function append(string $page, array $record): void
    {
        if (preg_match('/^[a-f0-9]{32}$/', $page) !== 1) {
            return;
        }

        try {
            $file = self::filePath($page);
            $isNewFile = ! file_exists($file);

            if ($isNewFile) {
                self::cleanupDue();

            }

            $size = @filesize($file);
            if ($size !== false && $size >= self::MAX_PAGE_BYTES) {
                LensStoreEncoder::markLimit($file, $page);

                return;
            }

            $line = self::encode($record);
            if ($line !== null) {
                @file_put_contents($file, $line."\n", FILE_APPEND | LOCK_EX);
            }
        } catch (\Throwable) {
            // Never break host app
        }
    }

    /**
     * @param  array<string, mixed>  $record
     *
     * @throws RandomException
     */
    public static function encode(array $record): ?string
    {
        return LensStoreEncoder::encode($record);
    }

    /**
     * @return null|array{
     *     page: string,
     *     project?: array<string, mixed>,
     *     laravel?: string,
     *     requests: list<array<string, mixed>>,
     *     cursor: ?string,
     *     truncated: bool
     * }
     */
    public static function get(string $page, ?string $since = null): ?array
    {
        if (preg_match('/^[a-f0-9]{32}$/', $page) !== 1) {
            return null;
        }

        $file = self::filePath($page);
        $handle = @fopen($file, 'r');
        if ($handle === false) {
            return null;
        }

        $size = (int) @filesize($file);
        $offset = $since !== null && ctype_digit($since) && (int) $since <= $size ? (int) $since : 0;

        @flock($handle, LOCK_SH);
        fseek($handle, $offset);
        $chunk = (string) stream_get_contents($handle);
        @flock($handle, LOCK_UN);
        fclose($handle);

        $end = strrpos($chunk, "\n");
        $chunk = $end === false ? '' : substr($chunk, 0, $end + 1);
        $records = self::decodeLines($chunk);

        return [
            'page' => $page,
            // Records hold v5 items; the panel reads them as frames of this project.
            ...($since === null ? ['project' => Envelope::project(), 'laravel' => app()->version()] : []),
            'requests' => $records,
            'cursor' => (string) ($offset + strlen($chunk)),
            'truncated' => $size >= self::MAX_PAGE_BYTES,
        ];
    }

    /** @return list<array<string, mixed>> */
    private static function decodeLines(string $chunk): array
    {
        $records = [];
        foreach (explode("\n", $chunk) as $line) {
            $decoded = $line === '' ? null : json_decode($line, true);
            if (is_array($decoded)) {
                /** @var array<string, mixed> $decoded */
                $records[] = $decoded;
            }
        }

        return $records;
    }

    /** @param  array<string, mixed>  $record */
    public static function appendBackend(array $record, ?string $directory = null): void
    {
        $line = self::encode($record);
        if ($line === null) {
            return;
        }

        try {
            $file = ($directory ?? self::directory()).DIRECTORY_SEPARATOR.'backend.jsonl';
            if (@file_put_contents($file, $line."\n", FILE_APPEND | LOCK_EX) === false) {
                return;
            }

            clearstatcache(true, $file);
            if ((int) @filesize($file) > self::MAX_BACKEND_BYTES) {
                self::trimBackend($file);
            }
        } catch (\Throwable) {
        }
    }

    /**
     * Appending is O(1) per request; the file is cut back to the newest records only once it passes
     * MAX_BACKEND_BYTES, and the cut keeps at most half that budget, so a rewrite happens once per
     * several megabytes of traffic instead of on every request without a Lens tab.
     */
    private static function trimBackend(string $file): void
    {
        $handle = @fopen($file, 'c+');
        if ($handle === false) {
            return;
        }

        @flock($handle, LOCK_EX);
        $lines = array_values(array_filter(explode("\n", (string) stream_get_contents($handle)), static fn (string $entry): bool => $entry !== ''));
        $kept = [];
        $bytes = 0;
        foreach (array_reverse(array_slice($lines, -self::MAX_BACKEND_RECORDS)) as $entry) {
            $bytes += strlen($entry) + 1;
            if ($kept !== [] && $bytes > intdiv(self::MAX_BACKEND_BYTES, 2)) {
                break;
            }
            $kept[] = $entry;
        }
        ftruncate($handle, 0);
        rewind($handle);
        fwrite($handle, implode("\n", array_reverse($kept))."\n");
        @flock($handle, LOCK_UN);
        fclose($handle);
    }

    /** @return list<array<string, mixed>> */
    public static function backend(?string $since = null): array
    {
        $file = self::directory().DIRECTORY_SEPARATOR.'backend.jsonl';
        $handle = @fopen($file, 'r');
        if ($handle === false) {
            return [];
        }

        @flock($handle, LOCK_SH);
        $content = (string) stream_get_contents($handle);
        @flock($handle, LOCK_UN);
        fclose($handle);

        /** @var list<array<string, mixed>> $records */
        $records = [];
        foreach (explode("\n", $content) as $line) {
            $decoded = $line === '' ? null : json_decode($line, true);
            if (is_array($decoded)) {
                $records[] = $decoded;
            }
        }

        $records = array_slice($records, -self::MAX_BACKEND_RECORDS);
        $at = $since === null ? false : array_search($since, array_column($records, 'id'), true);

        return $at === false ? $records : array_slice($records, $at + 1);
    }

    /**
     * @param  array{job_id: ?string, status: string, at: float, exception: string, record_id?: string}  $update
     * @param  null|array<string, mixed>  $record
     */
    public static function appendJob(string $requestId, array $update, ?array $record = null): void
    {
        LensJobStore::appendJob($requestId, $update, $record);
    }

    /**
     * @param  list<string>  $requestIds
     * @return array<string, list<array<mixed>>>
     */
    public static function jobUpdates(array $requestIds): array
    {
        return LensJobStore::jobUpdates($requestIds);
    }

    /** @param  list<string>  $lines */
    public static function prepend(string $page, array $lines): void
    {
        if ($lines === [] || preg_match('/^[a-f0-9]{32}$/', $page) !== 1) {
            return;
        }

        $handle = @fopen(self::filePath($page), 'c+');
        if ($handle === false) {
            return;
        }

        try {
            @flock($handle, LOCK_EX);
            $content = (string) stream_get_contents($handle);
            ftruncate($handle, 0);
            rewind($handle);
            fwrite($handle, implode("\n", $lines)."\n".$content);
        } finally {
            @flock($handle, LOCK_UN);
            fclose($handle);
        }
    }

    /** @return list<array<string, mixed>> */
    public static function jobRecords(string $page): array
    {
        return LensJobStore::jobRecords($page);
    }

    public static function cleanupDue(): void
    {
        LensStoreMaintenance::cleanupDue();
    }

    /** @api */
    public static function cleanup(): void
    {
        LensStoreMaintenance::cleanup();
    }
}
