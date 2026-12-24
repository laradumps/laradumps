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
        return array_filter(LensFile::readJson(self::path(self::FILE)), is_array(...));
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
        LensFile::updateJson(self::path(self::FILE), function (array $all) use ($key, $baseline): array {
            $all[$key] = $baseline;

            return $all;
        });

        return $baseline;
    }

    public static function rename(string $key, string $name): void
    {
        LensFile::updateJson(self::path(self::FILE), function (array $all) use ($key, $name) {
            if (! is_array($all[$key] ?? null)) {
                return;
            }

            $all[$key]['name'] = $name;

            return $all;
        });
    }

    public static function remove(string $key): void
    {
        LensFile::updateJson(self::path(self::FILE), function (array $all) use ($key) {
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
        $seen = LensFile::readJson(self::path(self::SEEN_FILE));
        $cold = ! array_key_exists($key, $seen) || $seen[$key] !== $commit;

        if ($cold) {
            LensFile::updateJson(self::path(self::SEEN_FILE), function (array $seen) use ($key, $commit): array {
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
        LensFile::updateJson(self::path(self::FILE), function (array $all) use ($key, $times): ?array {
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

    private static function path(string $name): string
    {
        return LensStore::directory().DIRECTORY_SEPARATOR.$name;
    }
}
