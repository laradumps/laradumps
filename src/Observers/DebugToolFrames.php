<?php

declare(strict_types=1);

namespace LaraDumps\LaraDumps\Observers;

final class DebugToolFrames
{
    private const array DEBUG_TOOLS = [
        '/vendor/barryvdh/laravel-debugbar/' => 'Debugbar',
        '/vendor/fruitcake/laravel-debugbar/' => 'Debugbar',
        '/vendor/laravel/telescope/' => 'Telescope',
        '/vendor/laravel/pulse/' => 'Pulse',
        '/vendor/itsgoingd/clockwork/' => 'Clockwork',
    ];

    /** @param array<int, array<string, mixed>> $frames */
    public static function first(array $frames): ?string
    {
        foreach ($frames as $frame) {
            $tool = is_string($frame['file'] ?? null) ? self::of(str_replace('\\', '/', $frame['file'])) : null;
            if ($tool !== null) {
                return $tool;
            }
        }

        return null;
    }

    public static function of(string $file): ?string
    {
        foreach (self::DEBUG_TOOLS as $path => $tool) {
            $at = strpos($file, $path);
            if ($at !== false) {
                return str_contains(substr($file, $at + strlen($path)), 'Middleware') ? null : $tool;
            }
        }

        return null;
    }
}
