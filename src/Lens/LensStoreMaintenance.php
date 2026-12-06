<?php

declare(strict_types=1);

namespace LaraDumps\LaraDumps\Lens;

final class LensStoreMaintenance
{
    public static function copyRedirects(string $oldPage, string $newFile): void
    {
        $oldFile = LensStore::filePath($oldPage);
        $lines = file_exists($oldFile) ? @file($oldFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) : false;
        if (! is_array($lines) || $lines === []) {
            return;
        }

        $carryLines = self::collectRecentRedirects($lines, microtime(true));
        if ($carryLines !== []) {
            @file_put_contents($newFile, implode("\n", array_reverse($carryLines))."\n", FILE_APPEND | LOCK_EX);
        }
    }

    public static function cleanupDue(): void
    {
        $marker = LensStore::directory().DIRECTORY_SEPARATOR.'.cleanup';
        $last = @filemtime($marker);
        if ($last !== false && $last > time() - LensStore::TTL_SECONDS) {
            return;
        }

        @touch($marker);
        self::cleanup();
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

    /**
     * @param  list<string>  $lines
     * @return list<string>
     */
    private static function collectRecentRedirects(array $lines, float $now): array
    {
        $carryLines = [];

        for ($i = count($lines) - 1; $i >= 0; $i--) {
            if (! self::isCarryableRedirect($lines[$i], $now)) {
                break;
            }

            $carryLines[] = $lines[$i];
            if (count($carryLines) >= LensStore::REDIRECT_CARRY_MAX) {
                break;
            }
        }

        return $carryLines;
    }

    private static function isCarryableRedirect(string $line, float $now): bool
    {
        $rec = json_decode($line, true);
        if (! is_array($rec) || ($rec['kind'] ?? '') !== 'redirect') {
            return false;
        }

        $startedAt = is_numeric($rec['started_at'] ?? null) ? (float) $rec['started_at'] : 0.0;

        return ($now - $startedAt) <= LensStore::REDIRECT_CARRY_SECONDS;
    }

    private static function unlinkExpiredFile(string $dir, string $file, int $cutoff): void
    {
        if ($file === '.' || $file === '..' || ! str_ends_with($file, '.jsonl')) {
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
}
