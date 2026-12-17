<?php

declare(strict_types=1);

namespace LaraDumps\LaraDumps\Support;

use Illuminate\Console\Command;

/**
 * LaraDumps turns itself off in a linked git worktree (one made with `git worktree add`), so several
 * worktrees running side by side do not each record Lens pages and run every observer.
 * Explicit ds() calls still reach the app. LARADUMPS_WORKTREE=true in the worktree's .env turns it back on.
 */
final class Worktree
{
    public const string ENV = 'LARADUMPS_WORKTREE';

    private const string WORKTREE_GITDIR = '#[/\\\\]worktrees[/\\\\][^/\\\\]+[/\\\\]?$#';

    private const int MAX_DEPTH = 32;

    private static ?bool $off = null;

    public static function off(): bool
    {
        if (self::$off !== null) {
            return self::$off;
        }

        $app = app();

        return self::$off = ! $app->runningUnitTests()
            && self::linked($app->basePath())
            && ! self::allowed();
    }

    /** @api Lets tests act as if the app ran in a worktree. */
    public static function fake(bool $off): void
    {
        self::$off = $off;
    }

    /** @api */
    public static function reset(): void
    {
        self::$off = null;
    }

    /** True when $dir, or the nearest folder above it with a .git entry, is a linked worktree. */
    public static function linked(string $dir): bool
    {
        for ($depth = 0; $depth < self::MAX_DEPTH; $depth++) {
            $git = $dir.DIRECTORY_SEPARATOR.'.git';

            if (is_dir($git)) {
                return false;
            }

            if (is_file($git)) {
                return self::pointsToWorktree(self::gitDir($dir, $git));
            }

            $parent = dirname($dir);
            if ($parent === $dir) {
                return false;
            }

            $dir = $parent;
        }

        return false;
    }

    /** Reads the `gitdir:` line of a .git file. */
    public static function gitDir(string $base, string $file): ?string
    {
        $pointer = trim((string) @file_get_contents($file));
        if (! str_starts_with($pointer, 'gitdir:')) {
            return null;
        }

        $target = trim(substr($pointer, 7));
        if (! str_starts_with($target, '/') && preg_match('/^[A-Za-z]:[\\\\\/]/', $target) !== 1) {
            return $base.DIRECTORY_SEPARATOR.$target;
        }

        return $target;
    }

    public static function allowed(): bool
    {
        $value = getenv(self::ENV);

        if (! is_string($value) || $value === '') {
            $value = $_ENV[self::ENV] ?? $_SERVER[self::ENV] ?? '';
        }

        return is_string($value) && filter_var($value, FILTER_VALIDATE_BOOLEAN);
    }

    /** Prints why a lens:* command has nothing to read here. Returns true when the command should stop. */
    public static function warnLensOff(Command $command): bool
    {
        if (! self::off()) {
            return false;
        }

        $command->warn('LaraDumps is off in this git worktree, so Lens records nothing here. Use the main checkout, or set '.self::ENV.'=true in this worktree\'s .env to turn it on.');

        return true;
    }

    private static function pointsToWorktree(?string $gitDir): bool
    {
        if ($gitDir === null) {
            return false;
        }

        // The pattern also covers Docker, where the gitdir path points to the host and cannot be read.
        return preg_match(self::WORKTREE_GITDIR, $gitDir) === 1
            || is_file($gitDir.DIRECTORY_SEPARATOR.'commondir');
    }
}
