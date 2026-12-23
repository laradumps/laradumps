<?php

declare(strict_types=1);

namespace LaraDumps\LaraDumps\Lens;

use Symfony\Component\Process\{ExecutableFinder, Process};

final class LensUpdateRunner
{
    public const int RUN_SECONDS = 600;

    /** @var null|\Closure(string): void */
    private static ?\Closure $runner = null;

    /**
     * @api
     *
     * @param  null|\Closure(string): void  $runner
     */
    public static function runUsing(?\Closure $runner): void
    {
        self::$runner = $runner;
    }

    /** @return array{started: bool, error?: string} */
    public static function run(): array
    {
        $refusal = self::refusal();
        if ($refusal !== null) {
            return ['started' => false, 'error' => $refusal];
        }

        @unlink(LensUpdates::path('update.exit'));
        @file_put_contents(LensUpdates::path('update.log'), '');
        @file_put_contents(LensUpdates::path('update.json'), json_encode(['started_at' => time()]), LOCK_EX);

        $script = sprintf(
            'cd %s && %s%s update %s -W --no-interaction --no-ansi > %s 2>&1; echo $? > %s',
            escapeshellarg(base_path()),
            self::home(),
            (string) self::composer(),
            implode(' ', array_map(escapeshellarg(...), LensUpdates::PACKAGES)),
            escapeshellarg(LensUpdates::path('update.log')),
            escapeshellarg(LensUpdates::path('update.exit')),
        );

        (self::$runner ?? static function (string $script): void {
            Process::fromShellCommandline('nohup sh -c '.escapeshellarg($script).' > /dev/null 2>&1 &')->run();
        })($script);

        return ['started' => true];
    }

    /** @return array{state: 'idle'|'running'|'done'|'failed', log: string} */
    public static function status(): array
    {
        $started = LensUpdates::readJson(LensUpdates::path('update.json'))['started_at'] ?? null;
        if (! is_int($started)) {
            return ['state' => 'idle', 'log' => ''];
        }

        $log = self::tail(LensUpdates::path('update.log'));
        $exit = @file_get_contents(LensUpdates::path('update.exit'));
        if ($exit === false) {
            return ['state' => $started > time() - self::RUN_SECONDS ? 'running' : 'failed', 'log' => $log];
        }

        if (trim($exit) !== '0') {
            return ['state' => 'failed', 'log' => $log];
        }

        return ['state' => 'done', 'log' => $log];
    }

    private static function refusal(): ?string
    {
        if (! app()->environment('local')) {
            return 'Updates run only when APP_ENV is local.';
        }

        if (PHP_OS_FAMILY === 'Windows') {
            return 'Updates from the browser do not run on Windows. Run '.LensUpdates::command().' yourself.';
        }

        if (self::status()['state'] === 'running') {
            return 'An update is already running.';
        }

        return self::composer() === null ? 'Composer was not found on this machine. Run '.LensUpdates::command().' yourself.' : null;
    }

    private static function composer(): ?string
    {
        $binary = (new ExecutableFinder())->find('composer');
        if ($binary !== null) {
            return escapeshellarg($binary);
        }

        $phar = base_path('composer.phar');

        return is_file($phar) ? escapeshellarg(PHP_BINARY).' '.escapeshellarg($phar) : null;
    }

    private static function home(): string
    {
        if (getenv('HOME') !== false || getenv('COMPOSER_HOME') !== false) {
            return '';
        }

        $home = function_exists('posix_getpwuid') ? (posix_getpwuid(posix_geteuid())['dir'] ?? null) : null;

        return is_string($home) && is_dir($home)
            ? 'HOME='.escapeshellarg($home).' '
            : 'COMPOSER_HOME='.escapeshellarg(LensUpdates::path('composer')).' ';
    }

    private static function tail(string $file): string
    {
        $lines = @file($file, FILE_IGNORE_NEW_LINES);

        return is_array($lines) ? implode("\n", array_slice($lines, -30)) : '';
    }
}
