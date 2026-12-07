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
        $tabFile = preg_match('/^(?:browser|redirects)-[a-f0-9]{32}\.json$/', $file) === 1;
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
}
