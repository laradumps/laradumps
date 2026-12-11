<?php

namespace LaraDumps\LaraDumps\Lens;

use Illuminate\Support\Facades\{DB, Process, Schema};

final class LensInspector
{
    /**
     * @param  array<string, mixed>  $record
     * @return null|array<mixed>
     */
    public static function queryBody(array $record, string $payload): ?array
    {
        foreach (is_array($record['payloads'] ?? null) ? $record['payloads'] : [] as $item) {
            if (is_array($item) && ($item['type'] ?? null) === 'queries' && ($item['id'] ?? null) === $payload && is_array($item['body'] ?? null)) {
                return $item['body'];
            }
        }

        return null;
    }

    /** @param array<mixed> $query */
    public static function sqlOf(array $query, string $key = 'sql'): string
    {
        $inner = is_array($query['query'] ?? null) ? $query['query'] : [];

        return is_string($inner[$key] ?? null) ? $inner[$key] : '';
    }

    /**
     * @param  array<mixed>  $query
     * @return array{rows?: list<array<string, mixed>>, error?: string}
     */
    public static function explainRows(array $query): array
    {
        $sql = rtrim(trim(self::sqlOf($query)), ';');

        if (! str_starts_with(strtolower($sql), 'select') || str_contains($sql, ';')) {
            return ['error' => 'Only a single SELECT can be explained.'];
        }

        try {
            $connection = DB::connection(is_string($query['connectionName'] ?? null) ? $query['connectionName'] : null);
            $prefix = $connection->getDriverName() === 'sqlite' ? 'EXPLAIN QUERY PLAN ' : 'EXPLAIN ';

            return ['rows' => array_values(array_map(fn (mixed $row): array => (array) $row, $connection->select($prefix.$sql)))];
        } catch (\Throwable $e) {
            return ['error' => mb_strimwidth($e->getMessage(), 0, 300, '...')];
        }
    }

    /**
     * @param  array<mixed>  $query
     * @return array{table?: string, indexes?: list<array<string, mixed>>}
     */
    public static function indexes(array $query): array
    {
        $pattern = self::sqlOf($query, 'pattern');
        $sql = $pattern !== '' ? $pattern : self::sqlOf($query);
        if (preg_match('/\bfrom\s+[`"\[]?([A-Za-z0-9_]+)/i', $sql, $match) !== 1) {
            return [];
        }

        try {
            $schema = Schema::connection(is_string($query['connectionName'] ?? null) ? $query['connectionName'] : null);
            $indexes = array_map(fn (array $index): array => array_intersect_key($index, array_flip(['name', 'columns', 'unique', 'primary'])), $schema->getIndexes($match[1]));
        } catch (\Throwable) {
            $indexes = [];
        }

        return ['table' => $match[1], 'indexes' => $indexes];
    }

    /** @return list<string> */
    public static function changedFiles(string $base): array
    {
        try {
            $result = Process::path(base_path())->timeout(5)->run(['git', 'diff', '--name-only', $base]);
        } catch (\Throwable) {
            return [];
        }

        if (! $result->successful()) {
            return [];
        }

        return array_slice(array_values(array_filter(explode("\n", trim($result->output())), static fn (string $line): bool => $line !== '')), 0, 50);
    }

    /**
     * @return null|array{file: string, line: int, start: int, code: string}
     */
    public static function snippet(mixed $file, mixed $line): ?array
    {
        $base = realpath(base_path());
        $real = is_string($file) ? realpath($file) : false;
        if ($base === false || $real === false || ! is_int($line) || $line < 1) {
            return null;
        }

        $relative = self::relative($real);
        if (! str_starts_with($real, $base.DIRECTORY_SEPARATOR) || str_starts_with($relative, 'vendor/') || ! str_ends_with($real, '.php') || ! is_file($real) || filesize($real) > 1048576) {
            return null;
        }

        $lines = @file($real, FILE_IGNORE_NEW_LINES);
        if (! is_array($lines) || $line > count($lines)) {
            return null;
        }

        $start = max(1, $line - 3);

        return [
            'file' => $relative,
            'line' => $line,
            'start' => $start,
            'code' => implode("\n", array_slice($lines, $start - 1, min(count($lines), $line + 3) - $start + 1)),
        ];
    }

    public static function relative(string $file): string
    {
        $file = str_replace('\\', '/', $file);
        $base = str_replace('\\', '/', base_path()).'/';

        return str_starts_with($file, $base) ? substr($file, strlen($base)) : $file;
    }

    /**
     * @return list<array<string, mixed>>
     */
    public static function records(): array
    {
        $records = [];
        $files = glob(LensStore::directory().DIRECTORY_SEPARATOR.'*.jsonl');
        foreach (is_array($files) ? $files : [] as $file) {
            $page = basename($file, '.jsonl');
            if ($page === 'backend') {
                continue;
            }
            foreach (LensStore::get($page)['requests'] ?? [] as $record) {
                $records[] = ['page' => $page] + $record;
            }
        }

        foreach (LensStore::backend() as $record) {
            $records[] = ['page' => 'backend'] + $record;
        }

        usort($records, fn (array $a, array $b): int => self::number($b['started_at'] ?? 0) <=> self::number($a['started_at'] ?? 0));

        return $records;
    }

    /** @return null|array<string, mixed> */
    public static function find(string $id): ?array
    {
        foreach (self::records() as $record) {
            if ($id === 'latest' || ($record['id'] ?? null) === $id) {
                return $record;
            }
        }

        return null;
    }

    public static function notFound(string $id): string
    {
        return "No request {$id}. Lens keeps each page 10 minutes after its last request: list them with lens:requests.";
    }

    public static function number(mixed $value): float
    {
        return is_numeric($value) ? (float) $value : 0.0;
    }
}
