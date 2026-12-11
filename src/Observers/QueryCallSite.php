<?php

declare(strict_types=1);

namespace LaraDumps\LaraDumps\Observers;

final class QueryCallSite
{
    /** @param array<int, array<string, mixed>> $frames */
    public static function of(array $frames): string
    {
        $skipped = QuerySourceResolver::skippedPaths();
        $vendor = QuerySourceResolver::sourcePaths()['vendor'];
        $isWindows = DIRECTORY_SEPARATOR === '\\';
        $chain = '';

        foreach ($frames as $frame) {
            $file = QuerySourceResolver::normalizedFile($frame, $isWindows) ?? $vendor;
            $chain .= str_starts_with($file, $vendor) || QuerySourceResolver::isSkipped($file, $skipped) ? '' : $file.':'.self::line($frame)."\n";
        }

        return $chain === '' ? '' : hash('xxh3', $chain);
    }

    /** @param array<string, mixed> $frame */
    private static function line(array $frame): int
    {
        return is_int($frame['line'] ?? null) ? $frame['line'] : 0;
    }
}
