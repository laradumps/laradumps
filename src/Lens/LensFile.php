<?php

declare(strict_types=1);

namespace LaraDumps\LaraDumps\Lens;

final class LensFile
{
    public static function read(string $file, int $offset = 0): ?string
    {
        $handle = @fopen($file, 'r');
        if ($handle === false) {
            return null;
        }

        try {
            @flock($handle, LOCK_SH);
            fseek($handle, $offset);

            return (string) stream_get_contents($handle);
        } finally {
            fclose($handle);
        }
    }

    /** @param  callable(resource): ?string  $change */
    public static function rewrite(string $file, callable $change): bool
    {
        $handle = @fopen($file, 'c+');
        if ($handle === false) {
            return false;
        }

        try {
            @flock($handle, LOCK_EX);
            $next = $change($handle);
            if ($next === null) {
                return false;
            }

            ftruncate($handle, 0);
            rewind($handle);

            return fwrite($handle, $next) !== false;
        } finally {
            fclose($handle);
        }
    }

    /** @return array<mixed> */
    public static function readJson(string $file): array
    {
        return self::decode(self::read($file));
    }

    /** @param  callable(array<mixed>): ?array<mixed>  $change */
    public static function updateJson(string $file, callable $change): void
    {
        self::rewrite($file, static function (mixed $handle) use ($change): ?string {
            $next = $change(self::decode((string) stream_get_contents($handle)));

            return $next === null ? null : (string) json_encode($next, JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
        });
    }

    /** @return array<mixed> */
    public static function decode(?string $content): array
    {
        $decoded = $content === null || $content === '' ? null : json_decode($content, true);

        return is_array($decoded) ? $decoded : [];
    }
}
