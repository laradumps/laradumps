<?php

declare(strict_types=1);

namespace LaraDumps\LaraDumps\Lens;

final class LensStoreMaintenance
{
    public static function cleanupDue(): void
    {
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

    private static function unlinkExpiredFile(string $dir, string $file, int $cutoff): void
    {
        $tabFile = preg_match('/^(?:browser|redirects|livewire)-[a-f0-9]{32}\.json$/', $file) === 1;
        if ($file === '.' || $file === '..' || (! str_ends_with($file, '.jsonl') && ! $tabFile)) {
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
