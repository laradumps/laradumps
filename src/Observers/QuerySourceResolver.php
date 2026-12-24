<?php

declare(strict_types=1);

namespace LaraDumps\LaraDumps\Observers;

use Illuminate\Pipeline\Pipeline;
use Illuminate\Routing\Pipeline as RoutingPipeline;
use LaraDumps\LaraDumpsCore\LaraDumps as CoreLaraDumps;
use ReflectionClass;

final class QuerySourceResolver
{
    private const int TRACE_FRAMES = 5;

    private const array SKIPPED_PATHS = [
        '/vendor/laravel/framework/src/Illuminate/Database/',
        '/vendor/laravel/framework/src/Illuminate/Events/',
        '/vendor/laravel/framework/src/Illuminate/Support/',
        '/vendor/laravel/framework/src/Illuminate/Collections/',
        '/vendor/laravel/framework/src/Illuminate/Foundation/Exceptions/',
        '/vendor/barryvdh/laravel-debugbar/',
        '/vendor/fruitcake/laravel-debugbar/',
        '/vendor/laravel/telescope/',
        '/vendor/laravel/pulse/',
        '/vendor/itsgoingd/clockwork/',
        '/vendor/laradumps/',
    ];

    private const array PIPELINE_CLASSES = [Pipeline::class, RoutingPipeline::class];

    /** @var null|list<string> */
    private static ?array $skippedPaths = null;

    /** @var null|array{base: string, vendor: string, entryPoints: list<string>, views: string} */
    private static ?array $sourcePaths = null;

    /** @var array<string, string> */
    private static array $viewSources = [];

    /**
     * @param  array<int, array<string, mixed>>  $frames
     * @return null|array{0: null|array{file: string, line: int}, 1: list<array{file: string, line: int}>}
     */
    public static function resolve(array $frames): ?array
    {
        $skipped = self::skippedPaths();
        $paths = self::sourcePaths();
        $isWindows = DIRECTORY_SEPARATOR === '\\';
        $source = null;
        $fallback = null;
        $trace = [];

        foreach ($frames as $frame) {
            $status = self::inspectFrame($frame, $skipped, $paths, $isWindows);
            if ($status === false) {
                return null;
            }
            if ($status === null) {
                continue;
            }

            if (self::recordCandidate($frame, $status, $paths['vendor'], $source, $fallback, $trace)) {
                break;
            }
        }

        return [$source ?? $fallback ?? $trace[0] ?? null, $trace];
    }

    /**
     * @param  array<int, array<string, mixed>>  $frames
     * @return null|array{file: string, line: int}
     */
    public static function appFrame(array $frames): ?array
    {
        $skipped = self::skippedPaths();
        $paths = self::sourcePaths();
        $isWindows = DIRECTORY_SEPARATOR === '\\';

        foreach ($frames as $frame) {
            $status = self::inspectFrame($frame, $skipped, $paths, $isWindows);

            if (is_array($status) && self::isAppSource($status[0]['file'], $paths['vendor'], $status[1], $frame)) {
                return $status[0];
            }
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $frame
     * @param  array{0: array{file: string, line: int}, 1: bool}  $status
     * @param  null|array{file: string, line: int}  $source
     * @param  null|array{file: string, line: int}  $fallback
     * @param  list<array{file: string, line: int}>  $trace
     */
    private static function recordCandidate(
        array $frame,
        array $status,
        string $vendorPath,
        ?array &$source,
        ?array &$fallback,
        array &$trace,
    ): bool {
        [$entry, $entryPoint] = $status;

        if ($source === null && self::isAppSource($entry['file'], $vendorPath, $entryPoint, $frame)) {
            $source = $entry;
        }

        $fallback ??= ! $entryPoint ? $entry : null;

        if (count($trace) < self::TRACE_FRAMES) {
            $trace[] = $entry;
        }

        return $source !== null && count($trace) >= self::TRACE_FRAMES;
    }

    /**
     * @param  array<string, mixed>  $frame
     * @param  list<string>  $skipped
     * @param  array{base: string, vendor: string, entryPoints: list<string>, views: string}  $paths
     * @return null|false|array{0: array{file: string, line: int}, 1: bool}
     */
    private static function inspectFrame(array $frame, array $skipped, array $paths, bool $isWindows): array|bool|null
    {
        $file = self::normalizedFile($frame, $isWindows);
        if ($file === null) {
            return null;
        }

        if (DebugToolFrames::of($file) !== null) {
            return false;
        }

        if (self::isSkipped($file, $skipped)) {
            return null;
        }

        $entry = self::toEntry($frame, $file, $paths['views']);

        return [$entry, in_array($entry['file'], $paths['entryPoints'], true)];
    }

    /** @param array<string, mixed> $frame */
    public static function normalizedFile(array $frame, bool $isWindows): ?string
    {
        if (! isset($frame['file']) || ! is_string($frame['file'])) {
            return null;
        }

        return $isWindows ? str_replace('\\', '/', $frame['file']) : $frame['file'];
    }

    /** @param list<string> $skipped */
    public static function isSkipped(string $file, array $skipped): bool
    {
        foreach ($skipped as $path) {
            if (str_contains($file, $path)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  array<string, mixed>  $frame
     * @return array{file: string, line: int}
     */
    private static function toEntry(array $frame, string $file, string $viewsPath): array
    {
        if (str_starts_with($file, $viewsPath) && is_string($frame['file'] ?? null)) {
            $file = self::viewSource($frame['file']);
        }

        return ['file' => $file, 'line' => is_int($frame['line'] ?? null) ? $frame['line'] : 0];
    }

    /** @param array<string, mixed> $frame */
    private static function isAppSource(string $file, string $vendorPath, bool $entryPoint, array $frame): bool
    {
        return ! $entryPoint && ! str_starts_with($file, $vendorPath) && ! self::passesThrough($frame);
    }

    /** @param array<string, mixed> $frame */
    private static function passesThrough(array $frame): bool
    {
        return in_array($frame['class'] ?? null, self::PIPELINE_CLASSES, true)
            && is_string($frame['function'] ?? null)
            && str_starts_with($frame['function'], '{closure');
    }

    /** @return array{base: string, vendor: string, entryPoints: list<string>, views: string} */
    public static function sourcePaths(): array
    {
        if (self::$sourcePaths !== null) {
            return self::$sourcePaths;
        }

        $base = str_replace('\\', '/', base_path()).'/';
        $compiled = config('view.compiled');

        return self::$sourcePaths = [
            'base' => $base,
            'vendor' => $base.'vendor/',
            'entryPoints' => [$base.'public/index.php', $base.'artisan', $base.'server.php'],
            'views' => str_replace('\\', '/', is_string($compiled) ? $compiled : storage_path('framework/views')).'/',
        ];
    }

    /** @return list<string> */
    public static function skippedPaths(): array
    {
        if (self::$skippedPaths !== null) {
            return self::$skippedPaths;
        }

        $own = [dirname(__DIR__), dirname((string) (new ReflectionClass(CoreLaraDumps::class))->getFileName())];

        return self::$skippedPaths = [
            ...self::SKIPPED_PATHS,
            ...array_map(fn (string $dir): string => str_replace('\\', '/', $dir).'/', $own),
        ];
    }

    private static function viewSource(string $compiled): string
    {
        if (isset(self::$viewSources[$compiled])) {
            return self::$viewSources[$compiled];
        }

        $tail = '';
        $size = @filesize($compiled);
        $handle = $size !== false ? @fopen($compiled, 'r') : false;

        if ($handle !== false) {
            fseek($handle, max(0, $size - 1024));
            $tail = (string) fread($handle, 1024);
            fclose($handle);
        }

        $source = preg_match('/\/\*\*PATH (.+?) ENDPATH\*\*\//', $tail, $match) === 1 ? $match[1] : $compiled;

        return self::$viewSources[$compiled] = str_replace('\\', '/', $source);
    }
}
