<?php

declare(strict_types=1);

namespace LaraDumps\LaraDumps\Lens;

use Throwable;

final class LensDebugTools
{
    public const string COOKIE = 'laradumps_lens_tools_off';

    private const array SWITCHABLE = ['telescope', 'debugbar', 'clockwork', 'pulse'];

    private const array PROVIDERS = [
        'Telescope' => 'Laravel\Telescope\TelescopeServiceProvider',
        'Pulse' => 'Laravel\Pulse\PulseServiceProvider',
        'Clockwork' => 'Clockwork\Support\Laravel\ClockworkServiceProvider',
    ];

    /** @var array<string, array{queries: int, ms: float}> */
    private static array $queries = [];

    /** @var list<string> */
    private static array $off = [];

    public static function reset(): void
    {
        self::$queries = [];
        self::$off = [];
    }

    public static function switchOff(?string $cookie): void
    {
        self::$off = array_values(array_intersect(self::SWITCHABLE, explode(',', (string) $cookie)));

        foreach (self::$off as $id) {
            try {
                self::stop($id);
            } catch (Throwable) {
            }
        }
    }

    public static function query(string $tool, float $ms): void
    {
        self::$queries[$tool] ??= ['queries' => 0, 'ms' => 0.0];
        self::$queries[$tool]['queries']++;
        self::$queries[$tool]['ms'] += $ms;
    }

    /** @return list<array{id: string, name: string, queries: int, ms: float, off: bool}> */
    public static function active(): array
    {
        $tools = [];

        foreach (['Telescope', 'Debugbar', 'Clockwork', 'Pulse'] as $name) {
            $id = strtolower($name);
            $queries = self::$queries[$name] ?? null;
            $off = in_array($id, self::$off, true);
            if ($queries !== null || $off || self::enabled($name)) {
                $tools[] = ['id' => $id, 'name' => $name, 'queries' => $queries['queries'] ?? 0, 'ms' => round($queries['ms'] ?? 0.0, 2), 'off' => $off];
            }
        }

        $xdebug = self::xdebugModes();
        if ($xdebug !== []) {
            $tools[] = ['id' => 'xdebug', 'name' => 'Xdebug ('.implode(', ', $xdebug).')', 'queries' => 0, 'ms' => 0.0, 'off' => false];
        }

        return $tools;
    }

    private static function stop(string $id): void
    {
        $app = app();

        match ($id) {
            'telescope' => is_callable($stop = ['Laravel\Telescope\Telescope', 'stopRecording']) ? $stop() : null,
            'pulse' => $app->bound('Laravel\Pulse\Pulse') ? $app->make('Laravel\Pulse\Pulse')->stopRecording() : null,
            'debugbar' => $app->bound('debugbar') ? $app->make('debugbar')->disable() : null,
            default => config(['clockwork.enable' => false]),
        };
    }

    private static function enabled(string $name): bool
    {
        try {
            $app = app();

            return match ($name) {
                'Debugbar' => $app->bound('debugbar') && (bool) $app->make('debugbar')->isEnabled(),
                'Telescope' => $app->providerIsLoaded(self::PROVIDERS[$name]) && (bool) config('telescope.enabled', true),
                'Pulse' => $app->providerIsLoaded(self::PROVIDERS[$name]) && (bool) config('pulse.enabled', true),
                'Clockwork' => $app->providerIsLoaded(self::PROVIDERS[$name]) && (bool) (config('clockwork.enable') ?? config('app.debug')),
                default => false,
            };
        } catch (Throwable) {
            return false;
        }
    }

    /** @return list<string> */
    private static function xdebugModes(): array
    {
        if (! extension_loaded('xdebug')) {
            return [];
        }

        $modes = function_exists('xdebug_info') ? xdebug_info('mode') : explode(',', (string) ini_get('xdebug.mode'));
        $modes = is_array($modes) ? array_filter($modes, is_string(...)) : [];

        return array_values(array_filter(array_map(trim(...), $modes), fn (string $m): bool => $m !== '' && $m !== 'off'));
    }
}
