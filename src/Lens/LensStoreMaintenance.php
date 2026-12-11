<?php

declare(strict_types=1);

namespace LaraDumps\LaraDumps\Lens;

use LaraDumps\LaraDumpsCore\Actions\Config;

final class LensStoreMaintenance
{
    public static function cleanupDue(): void
    {
        self::budgetDue();

        $marker = LensStore::directory().DIRECTORY_SEPARATOR.'.cleanup';
        $last = @filemtime($marker);
        if ($last !== false && $last > time() - LensStore::TTL_SECONDS) {
            return;
        }

        @touch($marker);
        self::cleanup();
        self::dropHistoryOlderThan(time() - LensHistory::MAX_AGE_SECONDS);
    }

    public static function cleanup(): void
    {
        $dir = LensStore::directory();
        $files = is_dir($dir) ? @scandir($dir) : false;
        if (! is_array($files)) {
            return;
        }

        $cutoff = time() - LensStore::TTL_SECONDS;
        foreach ($files as $file) {
            self::unlinkExpiredFile($dir, $file, $cutoff);
        }
    }

    public static function enforceBudget(int $maxBytes): void
    {
        $entries = self::storeFiles();
        $total = array_sum(array_column($entries, 2));
        if ($total <= $maxBytes) {
            return;
        }

        usort($entries, static fn (array $a, array $b): int => $a[1] <=> $b[1]);
        foreach ($entries as [$fullPath, , $size]) {
            if ($total <= $maxBytes) {
                return;
            }

            $total -= @unlink($fullPath) ? $size : 0;
        }
    }

    /**
     * @return list<array{string, int, int}>
     */
    private static function storeFiles(): array
    {
        $dir = LensStore::directory();
        $files = is_dir($dir) ? @scandir($dir) : false;
        $entries = [];
        foreach (is_array($files) ? $files : [] as $file) {
            $fullPath = $dir.DIRECTORY_SEPARATOR.$file;
            if (self::isStoreFile($file) && is_file($fullPath)) {
                $entries[] = [$fullPath, (int) @filemtime($fullPath), (int) @filesize($fullPath)];
            }
        }

        return $entries;
    }

    public static function limitMb(): int
    {
        $limit = Config::get('lens.store_mb', LensStore::STORE_MB);

        return is_numeric($limit) && $limit >= 1 ? min((int) $limit, LensStore::STORE_MB_MAX) : LensStore::STORE_MB;
    }

    /** @return array{used_bytes: int, limit_mb: int, history_bytes: int} */
    public static function usage(): array
    {
        return [
            'used_bytes' => array_sum(array_column(self::storeFiles(), 2)),
            'limit_mb' => self::limitMb(),
            'history_bytes' => (int) @filesize(LensHistory::file()),
        ];
    }

    /** @return array{0: int, 1: array<string, mixed>} */
    public static function update(mixed $limitMb): array
    {
        $error = self::setLimit($limitMb);

        return $error === null ? [200, ['ok' => true, 'store' => self::usage()]] : [422, ['error' => $error]];
    }

    public static function setLimit(mixed $limitMb): ?string
    {
        $limit = filter_var($limitMb, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => LensStore::STORE_MB_MAX]]);
        if ($limit === false) {
            return 'Store limit must be between 1 and '.LensStore::STORE_MB_MAX.' MB.';
        }

        if (! Config::exists()) {
            return 'laradumps.yaml not found.';
        }

        Config::set('lens.store_mb', $limit);
        self::enforceBudget($limit * 1048576);

        return null;
    }

    private static function budgetDue(): void
    {
        $marker = LensStore::directory().DIRECTORY_SEPARATOR.'.budget';
        $last = @filemtime($marker);
        if ($last !== false && $last > time() - LensStore::BUDGET_CHECK_SECONDS) {
            return;
        }

        @touch($marker);
        self::enforceBudget(self::limitMb() * 1048576);
    }

    private static function isStoreFile(string $file): bool
    {
        return str_ends_with($file, '.jsonl') || preg_match('/^(?:browser|redirects|livewire)-[a-f0-9]{32}\.json$/', $file) === 1;
    }

    private static function unlinkExpiredFile(string $dir, string $file, int $cutoff): void
    {
        if (! self::isStoreFile($file)) {
            return;
        }

        $fullPath = $dir.DIRECTORY_SEPARATOR.$file;
        if (! is_file($fullPath)) {
            return;
        }

        $mtime = @filemtime($fullPath);
        if ($mtime !== false && $mtime < $cutoff) {
            @unlink($fullPath);
        }
    }

    public static function dropHistoryOlderThan(float $cutoff): void
    {
        $handle = @fopen(LensHistory::file(), 'c+');
        if ($handle === false) {
            return;
        }

        try {
            @flock($handle, LOCK_EX);
            $first = fgets($handle);
            if ($first === false || self::startedAt($first) >= $cutoff) {
                return;
            }

            $kept = '';
            while (($line = fgets($handle)) !== false) {
                $kept .= $kept !== '' || self::startedAt($line) >= $cutoff ? $line : '';
            }

            ftruncate($handle, 0);
            rewind($handle);
            fwrite($handle, $kept);
        } finally {
            @flock($handle, LOCK_UN);
            fclose($handle);
        }
    }

    private static function startedAt(string $line): float
    {
        return preg_match('/"started_at":([0-9.]+)/', $line, $match) === 1 ? (float) $match[1] : 0.0;
    }
}
