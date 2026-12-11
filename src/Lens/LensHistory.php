<?php

namespace LaraDumps\LaraDumps\Lens;

use Illuminate\Http\Request;
use LaraDumps\LaraDumpsCore\Actions\Config;

final class LensHistory
{
    public const int MAX_BYTES = 16777216;

    public const int MAX_RESULTS = 200;

    public const int MAX_AGE_SECONDS = 604800;

    public static function enabled(): bool
    {
        return Config::lensObserver('history');
    }

    public static function file(): string
    {
        return LensStore::directory().DIRECTORY_SEPARATOR.'history.ndjson';
    }

    /** @param  array<string, mixed>  $record */
    public static function append(array $record): void
    {
        try {
            $line = LensStore::encode($record);
            if ($line === null) {
                return;
            }

            $file = self::file();
            clearstatcache(true, $file);
            if ((int) @filesize($file) > self::MAX_BYTES) {
                self::keepNewestHalf($file);
            }

            @file_put_contents($file, $line."\n", FILE_APPEND | LOCK_EX);
        } catch (\Throwable) {
        }
    }

    public static function clear(): void
    {
        @unlink(self::file());
    }

    /** @return array{text: ?string, status: ?string, from: ?float, to: ?float} */
    public static function filters(Request $request): array
    {
        $string = static fn (string $key): ?string => is_string($request->query($key)) ? $request->query($key) : null;
        $time = static fn (string $key): ?float => is_numeric($request->query($key)) ? (float) $request->query($key) : null;

        return ['text' => $string('q'), 'status' => $string('status'), 'from' => $time('from'), 'to' => $time('to')];
    }

    /**
     * @param  array{text?: ?string, status?: ?string, from?: ?float, to?: ?float}  $filters
     * @return list<array<string, mixed>>
     */
    public static function search(array $filters): array
    {
        $text = strtolower(trim($filters['text'] ?? ''));
        $status = trim($filters['status'] ?? '');
        $needle = substr((string) json_encode($text, JSON_INVALID_UTF8_SUBSTITUTE), 1, -1);

        $found = [];
        foreach (self::newestFirst() as $line) {
            $record = $needle === '' || str_contains(strtolower($line), $needle) ? self::decode($line) : null;
            if ($record === null || ! self::inWindow($record, $filters['from'] ?? null, $filters['to'] ?? null) || ! self::hasStatus($record, $status) || ! self::mentions($record, $text)) {
                continue;
            }

            unset($record['payloads']);
            $found[] = $record;
            if (count($found) >= self::MAX_RESULTS) {
                break;
            }
        }

        return $found;
    }

    /**
     * @param  list<string>  $ids
     * @return list<array<string, mixed>>
     */
    public static function lookup(array $ids): array
    {
        return self::enabled() ? self::find($ids) : [];
    }

    /**
     * @param  list<string>  $ids
     * @return list<array<string, mixed>>
     */
    public static function find(array $ids): array
    {
        $wanted = array_flip(array_filter($ids, static fn (string $id): bool => preg_match('/^[A-Za-z0-9_-]{1,64}$/', $id) === 1));
        if ($wanted === []) {
            return [];
        }

        $found = [];
        foreach (self::newestFirst() as $line) {
            $id = preg_match('/^\{"id":"([A-Za-z0-9_-]{1,64})"/', $line, $match) === 1 ? $match[1] : '';
            $record = isset($wanted[$id]) ? self::decode($line) : null;
            if ($record !== null) {
                $found[] = $record;
                unset($wanted[$id]);
            }
        }

        return $found;
    }

    /** @return null|array<string, mixed> */
    private static function decode(string $line): ?array
    {
        /** @var null|array<string, mixed> $decoded */
        $decoded = json_decode($line, true);

        return is_array($decoded) ? $decoded : null;
    }

    /** @param  array<string, mixed>  $record */
    private static function inWindow(array $record, ?float $from, ?float $to): bool
    {
        $at = is_numeric($record['started_at'] ?? null) ? (float) $record['started_at'] : 0.0;

        return ($from === null || $at >= $from) && ($to === null || $at <= $to);
    }

    /** @param  array<string, mixed>  $record */
    private static function hasStatus(array $record, string $status): bool
    {
        $code = is_numeric($record['status'] ?? null) ? (string) (int) $record['status'] : '';

        return $status === '' || (strlen($status) === 1 ? str_starts_with($code, $status) : $code === $status);
    }

    /** @param  array<string, mixed>  $record */
    private static function mentions(array $record, string $text): bool
    {
        $fields = array_map(static fn (mixed $value): string => is_scalar($value) ? (string) $value : '', [$record['method'] ?? '', $record['path'] ?? '', $record['route'] ?? '', $record['route_uri'] ?? '']);

        return $text === '' || str_contains(strtolower(implode(' ', $fields)), $text);
    }

    /** @return list<string> */
    private static function newestFirst(): array
    {
        $content = @file_get_contents(self::file());
        if (! is_string($content) || $content === '') {
            return [];
        }

        return array_reverse(array_values(array_filter(explode("\n", $content), static fn (string $line): bool => $line !== '')));
    }

    private static function keepNewestHalf(string $file): void
    {
        $handle = @fopen($file, 'c+');
        if ($handle === false) {
            return;
        }

        try {
            @flock($handle, LOCK_EX);
            fseek($handle, -intdiv(self::MAX_BYTES, 2), SEEK_END);
            fgets($handle);
            $rest = (string) stream_get_contents($handle);
            ftruncate($handle, 0);
            rewind($handle);
            fwrite($handle, $rest);
        } finally {
            @flock($handle, LOCK_UN);
            fclose($handle);
        }
    }
}
