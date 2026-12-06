<?php

declare(strict_types=1);

namespace LaraDumps\LaraDumps\Lens;

final class LensGit
{
    /** @return null|array{branch: ?string, commit: ?string} */
    public static function head(?string $base = null): ?array
    {
        $base ??= base_path();
        $git = $base.DIRECTORY_SEPARATOR.'.git';

        if (is_file($git)) {
            $git = self::resolveGitDir($base, $git);
            if ($git === null) {
                return null;
            }
        }

        $head = trim((string) @file_get_contents($git.DIRECTORY_SEPARATOR.'HEAD'));
        if ($head === '') {
            return null;
        }

        if (! str_starts_with($head, 'ref:')) {
            return preg_match('/^[0-9a-f]{40}$/', $head) === 1 ? ['branch' => null, 'commit' => $head] : null;
        }

        $ref = trim(substr($head, 4));

        return [
            'branch' => str_starts_with($ref, 'refs/heads/') ? substr($ref, 11) : $ref,
            'commit' => self::resolve($git, $ref),
        ];
    }

    private static function resolveGitDir(string $base, string $git): ?string
    {
        $pointer = trim((string) @file_get_contents($git));
        if (! str_starts_with($pointer, 'gitdir:')) {
            return null;
        }

        $target = trim(substr($pointer, 7));
        if (! str_starts_with($target, '/') && preg_match('/^[A-Za-z]:[\\\\\/]/', $target) !== 1) {
            return $base.DIRECTORY_SEPARATOR.$target;
        }

        return $target;
    }

    private static function resolve(string $git, string $ref): ?string
    {
        $dirs = [$git];
        $common = trim((string) @file_get_contents($git.DIRECTORY_SEPARATOR.'commondir'));
        if ($common !== '') {
            $dirs[] = str_starts_with($common, '/') ? $common : $git.DIRECTORY_SEPARATOR.$common;
        }

        return self::findRefInDirs($dirs, $ref) ?? self::findPackedRef($dirs, $ref);
    }

    /** @param list<string> $dirs */
    private static function findRefInDirs(array $dirs, string $ref): ?string
    {
        foreach ($dirs as $dir) {
            $sha = trim((string) @file_get_contents($dir.DIRECTORY_SEPARATOR.$ref));
            if (preg_match('/^[0-9a-f]{40}$/', $sha) === 1) {
                return $sha;
            }
        }

        return null;
    }

    /** @param list<string> $dirs */
    private static function findPackedRef(array $dirs, string $ref): ?string
    {
        foreach ($dirs as $dir) {
            $packed = @file($dir.DIRECTORY_SEPARATOR.'packed-refs', FILE_IGNORE_NEW_LINES);
            $match = is_array($packed) ? self::matchPackedRef($packed, $ref) : null;
            if ($match !== null) {
                return $match;
            }
        }

        return null;
    }

    /** @param list<string> $lines */
    private static function matchPackedRef(array $lines, string $ref): ?string
    {
        foreach ($lines as $line) {
            if (str_ends_with($line, ' '.$ref) && preg_match('/^([0-9a-f]{40}) /', $line, $match) === 1) {
                return $match[1];
            }
        }

        return null;
    }
}
