<?php

declare(strict_types=1);

namespace LaraDumps\LaraDumps\Lens;

use Composer\Autoload\ClassLoader;
use ReflectionClass;
use Throwable;

final class LensPluginDiscovery
{
    public static function register(?string $installedJson = null, ?string $cacheFile = null): void
    {
        try {
            $installedJson ??= self::installedJson();
            $cacheFile ??= app()->bootstrapPath('cache/laradumps-lens.php');

            foreach (self::classes($installedJson, $cacheFile) as $class) {
                self::add($class);
            }
        } catch (Throwable) {
        }
    }

    /** @return list<string> */
    public static function classes(string $installedJson, string $cacheFile): array
    {
        if (! is_file($installedJson)) {
            return [];
        }

        if (is_file($cacheFile) && filemtime($cacheFile) >= filemtime($installedJson)) {
            $cached = require $cacheFile;

            return is_array($cached) ? array_values(array_filter($cached, is_string(...))) : [];
        }

        $classes = self::parse($installedJson);
        @file_put_contents($cacheFile, '<?php return '.var_export($classes, true).';'.PHP_EOL, LOCK_EX);

        return $classes;
    }

    /** @return list<string> */
    private static function parse(string $installedJson): array
    {
        $raw = file_get_contents($installedJson);
        $decoded = is_string($raw) ? json_decode($raw, true) : null;
        $packages = data_get($decoded, 'packages', $decoded);

        $classes = [];
        foreach (is_array($packages) ? $packages : [] as $package) {
            $classes = [...$classes, ...self::declared($package)];
        }

        return array_values(array_unique($classes));
    }

    /** @return list<string> */
    private static function declared(mixed $package): array
    {
        $declared = data_get($package, 'extra.laradumps.lens');
        if (! is_array($declared)) {
            return [];
        }

        return array_values(array_filter($declared, static fn (mixed $class): bool => is_string($class) && $class !== ''));
    }

    private static function add(string $class): void
    {
        if (! class_exists($class)) {
            return;
        }

        $instance = app($class);
        if ($instance instanceof LensPlugin) {
            Lens::plugin($instance);
        } elseif ($instance instanceof LensScreenAdapter) {
            Lens::extend($instance->id(), $instance);
        }
    }

    private static function installedJson(): string
    {
        $loader = (new ReflectionClass(ClassLoader::class))->getFileName();

        return is_string($loader) ? dirname($loader).'/installed.json' : '';
    }
}
