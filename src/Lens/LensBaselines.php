<?php

namespace LaraDumps\LaraDumps\Lens;

final class LensBaselines
{
    public const string FILE = 'baselines.json';

    public const string SEEN_FILE = 'seen.json';

    /** @param array<string, mixed> $record */
    public static function keyOf(array $record): ?string
    {
        $uri = $record['route_uri'] ?? null;
        if (($record['kind'] ?? null) === 'job' || ! is_string($uri) || $uri === '') {
            return null;
        }

        return strtoupper(is_string($record['method'] ?? null) ? $record['method'] : 'GET').' /'.ltrim($uri, '/');
    }

    /** @return array<string, array<mixed>> */
    public static function all(): array
    {
        return array_filter(self::read(self::FILE), is_array(...));
    }

    /**
     * @param  array<string, mixed>  $record
     * @return null|array<string, mixed>
     */
    public static function save(array $record, string $name): ?array
    {
        $key = self::keyOf($record);
        if ($key === null) {
            return null;
        }

        $baseline = ['key' => $key, 'name' => $name, 'saved_at' => time()] + self::snapshot($record);
        self::update(self::FILE, function (array $all) use ($key, $baseline): array {
            $all[$key] = $baseline;

            return $all;
        });

        return $baseline;
    }

    public static function rename(string $key, string $name): void
    {
        self::update(self::FILE, function (array $all) use ($key, $name) {
            if (! is_array($all[$key] ?? null)) {
                return;
            }

            $all[$key]['name'] = $name;

            return $all;
        });
    }

    public static function remove(string $key): void
    {
        self::update(self::FILE, function (array $all) use ($key) {
            if (! isset($all[$key])) {
                return;
            }

            unset($all[$key]);

            return $all;
        });
    }

    /**
     * @param  array<string, mixed>  $record
     */
    public static function observe(array $record): bool
    {
        $key = self::keyOf($record);
        if ($key === null) {
            return false;
        }

        $commit = is_array($record['git'] ?? null) ? ($record['git']['commit'] ?? null) : null;
        $seen = self::read(self::SEEN_FILE);
        $cold = ! array_key_exists($key, $seen) || $seen[$key] !== $commit;

        if ($cold) {
            self::update(self::SEEN_FILE, function (array $seen) use ($key, $commit): array {
                $seen[$key] = $commit;

                return $seen;
            });

            return true;
        }

        $baseline = self::all()[$key] ?? null;
        if (is_array($baseline) && ($baseline['cold'] ?? false) === true && self::baselineCommit($baseline) === $commit) {
            self::clearColdFlag($key, $record);
        }

        return false;
    }

    /** @param array<string, mixed> $baseline */
    private static function baselineCommit(array $baseline): ?string
    {
        $git = $baseline['git'] ?? null;

        return is_array($git) && is_string($git['commit'] ?? null) ? $git['commit'] : null;
    }

    /** @param array<string, mixed> $record */
    private static function clearColdFlag(string $key, array $record): void
    {
        $times = array_intersect_key(self::snapshot($record), array_flip(['duration_ms', 'query_ms', 'memory', 'timeline']));
        self::update(self::FILE, function (array $all) use ($key, $times): ?array {
            $current = $all[$key] ?? null;
            if (! is_array($current)) {
                return null;
            }

            $all[$key] = ['cold' => false] + $times + $current;

            return $all;
        });
    }

    /**
     * @param  array<string, mixed>  $record
     * @return array<string, mixed>
     */
    public static function snapshot(array $record): array
    {
        $summary = is_array($record['summary'] ?? null) ? $record['summary'] : [];
        $overflow = is_array($summary['overflow'] ?? null) ? $summary['overflow'] : [];

        return [
            'record_id' => $record['id'] ?? null,
            'method' => $record['method'] ?? null,
            'uri' => $record['route_uri'] ?? null,
            'action' => $record['action'] ?? null,
            'git' => $record['git'] ?? null,
            'cold' => ($record['cold'] ?? false) === true,
            'status' => $record['status'] ?? null,
            'queries' => (int) (self::number($summary['queries'] ?? 0) + self::number($overflow['queries'] ?? 0)),
            'n_plus_one' => (int) self::number($summary['n_plus_one'] ?? 0),
            'duplicates' => (int) self::number($summary['duplicates'] ?? 0),
            'duration_ms' => self::number($record['duration_ms'] ?? 0),
            'query_ms' => round(self::number($summary['query_ms'] ?? 0) + self::number($summary['overflow_query_ms'] ?? 0), 2),
            'memory' => (int) self::number($record['memory'] ?? 0),
            'timeline' => is_array($record['timeline'] ?? null) ? $record['timeline'] : [],
            'shapes' => self::shapes(
                is_array($record['payloads'] ?? null) ? $record['payloads'] : [],
                is_array($summary['overflow_shapes'] ?? null) ? $summary['overflow_shapes'] : []
            ),
        ];
    }

    public static function normalize(string $sql): string
    {
        return LensQueryShapes::normalize($sql);
    }

    /**
     * @param  array<int, mixed>  $payloads
     * @param  array<int, mixed>  $overflow
     * @return list<array{sql: string, count: int, ms: float, n_plus_one: bool, file: ?string, line: ?int, payload: ?string}>
     */
    public static function shapes(array $payloads, array $overflow = []): array
    {
        return LensQueryShapes::collect($payloads, $overflow);
    }

    private static function number(mixed $value): float
    {
        return is_numeric($value) ? (float) $value : 0.0;
    }

    /** @return array<string, mixed> */
    private static function read(string $name): array
    {
        $raw = @file_get_contents(LensStore::directory().DIRECTORY_SEPARATOR.$name);
        $data = is_string($raw) ? json_decode($raw, true) : null;

        return is_array($data) ? $data : [];
    }

    /** @param callable(array<string, mixed>): ?array<string, mixed> $change */
    private static function update(string $name, callable $change): void
    {
        $dir = LensStore::directory();
        if (! is_dir($dir) && ! @mkdir($dir, 0755, true) && ! is_dir($dir)) {
            return;
        }

        $handle = @fopen($dir.DIRECTORY_SEPARATOR.$name, 'c+');
        if ($handle === false) {
            return;
        }

        try {
            if (! flock($handle, LOCK_EX)) {
                return;
            }

            $data = json_decode((string) stream_get_contents($handle), true);
            $next = $change(is_array($data) ? $data : []);
            if ($next !== null) {
                ftruncate($handle, 0);
                rewind($handle);
                fwrite($handle, (string) json_encode($next, JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE));
                fflush($handle);
            }

            flock($handle, LOCK_UN);
        } finally {
            fclose($handle);
        }
    }
}
