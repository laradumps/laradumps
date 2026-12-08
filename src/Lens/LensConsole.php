<?php

declare(strict_types=1);

namespace LaraDumps\LaraDumps\Lens;

use Illuminate\Console\Events\{CommandFinished, CommandStarting};
use Illuminate\Support\Facades\Event;
use Throwable;

final class LensConsole
{
    private const array SKIP = [
        'queue:work', 'queue:listen', 'horizon', 'horizon:work', 'schedule:work', 'schedule:run', 'serve',
        'octane:start', 'octane:frankenphp', 'octane:roadrunner', 'octane:swoole', 'reverb:start', 'pail',
        'tinker', 'list', 'help', 'completion', 'package:discover', '_complete',
        'vendor:publish', 'config:cache', 'config:clear', 'route:cache', 'route:clear', 'view:cache', 'view:clear',
        'optimize', 'optimize:clear', 'event:cache', 'event:clear', 'cache:clear', 'clear-compiled', 'storage:link', 'key:generate',
    ];

    /** @var null|array{command: string, record: string, depth: int} */
    private static ?array $capture = null;

    public static function active(): bool
    {
        return self::$capture !== null;
    }

    public static function register(): void
    {
        Event::listen(CommandStarting::class, static fn (CommandStarting $event) => self::start($event));
        Event::listen(CommandFinished::class, static fn (CommandFinished $event) => self::finish($event));
    }

    private static function start(CommandStarting $event): void
    {
        if (self::$capture !== null) {
            self::$capture['depth']++;

            return;
        }

        $command = $event->command;

        if ($command === '' || in_array($command, self::SKIP, true) || str_starts_with($command, 'ds:') || str_starts_with($command, 'lens:') || str_starts_with($command, 'laradumps:') || Lens::recording()) {
            return;
        }

        $record = bin2hex(random_bytes(8));
        Lens::begin($record);
        self::$capture = ['command' => self::line($event, $command), 'record' => $record, 'depth' => 0];
    }

    private static function finish(CommandFinished $event): void
    {
        if (self::$capture === null) {
            return;
        }

        if (self::$capture['depth'] > 0) {
            self::$capture['depth']--;

            return;
        }

        $capture = self::$capture;
        self::$capture = null;
        $pending = Lens::end();

        if ($pending === null) {
            return;
        }

        LensStore::appendBackend([
                'id' => $capture['record'],
                'kind' => 'command',
                'method' => 'ARTISAN',
                'path' => $capture['command'],
                'route' => $event->command,
                'status' => $event->exitCode === 0 ? 200 : 500,
                'duration_ms' => round((hrtime(true) - $pending['start_hrtime']) / 1e6, 2),
                'started_at' => $pending['started_at'],
                'payloads' => $pending['payloads'],
                'dropped' => $pending['dropped'],
                'summary' => $pending['summary'],
        ]);
    }

    private static function line(CommandStarting $event, string $command): string
    {
        try {
            $input = (string) preg_replace("/'([^'\\s]*)'/", '$1', (string) $event->input);

            return $input !== '' ? $input : $command;
        } catch (Throwable) {
            return $command;
        }
    }

    /** @api */
    public static function reset(): void
    {
        self::$capture = null;
    }
}
