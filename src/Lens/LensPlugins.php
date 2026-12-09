<?php

declare(strict_types=1);

namespace LaraDumps\LaraDumps\Lens;

use Closure;
use Composer\InstalledVersions;
use LaraDumps\LaraDumpsCore\Actions\Config;

final class LensPlugins
{
    /** @var array<string, LensPlugin> */
    private static array $plugins = [];

    /** @var null|Closure(list<string>, ?LensPlugin): bool */
    private static ?Closure $detectOverride = null;

    /** @var list<string> */
    public const array OFFICIAL = ['brain', 'livewire', 'inertia'];

    /** @var array<string, int> */
    private static array $booted = [];

    /** @var array<string, array{asset: string, matcher: Closure(string): bool}> */
    private static array $clientScripts = [];

    public static function register(LensPlugin $plugin): void
    {
        $clean = preg_replace('/[^a-zA-Z0-9_-]/', '', $plugin->id());
        $id = is_string($clean) && $clean !== '' ? strtolower($clean) : '';
        if ($id === '') {
            return;
        }

        self::$plugins[$id] = $plugin;
    }

    public static function boot(): void
    {
        $scope = spl_object_id(app());
        foreach (self::$plugins as $id => $plugin) {
            if ((self::$booted[$id] ?? null) === $scope) {
                continue;
            }
            if (! self::isActivePlugin($plugin)) {
                continue;
            }

            self::$booted[$id] = $scope;
            $plugin->register();
        }
    }

    public static function clientScript(string $pluginId, string $asset, Closure $matcher): void
    {
        self::$clientScripts[strtolower($pluginId)] = [
            'asset' => $asset,
            'matcher' => $matcher,
        ];
    }

    /** @return list<string> */
    public static function clientScriptsForHtml(string $html): array
    {
        $assets = [];
        foreach (self::$plugins as $id => $plugin) {
            if (! self::isActivePlugin($plugin)) {
                continue;
            }
            self::bootSingle($id, $plugin);

            $script = self::$clientScripts[$id] ?? null;
            if ($script !== null && ($script['matcher'])($html)) {
                $assets[] = $script['asset'];
            }
        }

        return $assets;
    }

    /** @return array<string, LensPlugin> */
    public static function all(): array
    {
        return self::$plugins;
    }

    public static function get(string $id): ?LensPlugin
    {
        return self::$plugins[strtolower($id)] ?? null;
    }

    /** @api */
    public static function reset(): void
    {
        self::$plugins = [];
        self::$booted = [];
        self::$clientScripts = [];
        self::$detectOverride = null;
    }

    /**
     * @api
     *
     * @param  null|Closure(list<string>, ?LensPlugin): bool  $resolver
     */
    public static function detectUsing(?Closure $resolver): void
    {
        self::$detectOverride = $resolver;
        self::$booted = [];
        self::$clientScripts = [];
    }

    public static function configKey(LensPlugin|string $plugin): string
    {
        $id = self::resolveId($plugin);

        return $id === 'brain' ? 'app.observers.brain' : 'lens.observers.'.$id;
    }

    public static function isDetected(LensPlugin|string $plugin): bool
    {
        $instance = is_string($plugin) ? self::get($plugin) : $plugin;
        if (! $instance instanceof LensPlugin) {
            return false;
        }

        return self::isInstalled($instance);
    }

    public static function isInstalled(LensPlugin $plugin): bool
    {
        $detects = $plugin->detects();
        if (self::$detectOverride instanceof Closure) {
            return (self::$detectOverride)($detects, $plugin);
        }

        if ($detects === []) {
            return true;
        }

        foreach ($detects as $package) {
            if ($package !== '' && InstalledVersions::isInstalled($package)) {
                return true;
            }
        }

        return self::hasOfficialFixtureClass($plugin);
    }

    public static function hasDetectOverride(): bool
    {
        return self::$detectOverride instanceof Closure;
    }

    /** @param list<string> $detects */
    public static function runDetectOverride(array $detects, ?LensPlugin $plugin = null): bool
    {
        if (! self::$detectOverride instanceof Closure) {
            return false;
        }

        return (self::$detectOverride)($detects, $plugin);
    }

    public static function isEnabled(LensPlugin|string $plugin): bool
    {
        $id = self::resolveId($plugin);
        if (in_array($id, self::OFFICIAL, true) && Config::get(self::configKey($id)) === null) {
            return true;
        }

        return $id === 'brain' ? Config::observer('brain') : Config::lensObserver($id);
    }

    public static function isActive(string $id): bool
    {
        $plugin = self::get($id);
        if (! $plugin instanceof LensPlugin) {
            return $id === 'brain' ? Config::observer('brain') : Config::lensObserver($id);
        }

        return self::isActivePlugin($plugin);
    }

    public static function setEnabled(string $id, bool $enabled): ?string
    {
        if (! Config::exists()) {
            return 'laradumps.yaml not found.';
        }

        $clean = strtolower($id);
        Config::set(self::configKey($clean), $enabled);

        if ($enabled) {
            $plugin = self::get($clean);
            if ($plugin instanceof LensPlugin) {
                self::bootSingle($clean, $plugin);
            }
        }

        return null;
    }

    public static function bootSingle(string $id, LensPlugin $plugin): void
    {
        $scope = spl_object_id(app());
        if ((self::$booted[$id] ?? null) === $scope || ! self::isActivePlugin($plugin)) {
            return;
        }

        self::$booted[$id] = $scope;
        $plugin->register();
    }

    public static function isActivePlugin(LensPlugin $plugin): bool
    {
        return LensPluginVersion::isCompatible($plugin) && self::isInstalled($plugin) && self::isEnabled($plugin);
    }

    private static function hasOfficialFixtureClass(LensPlugin $plugin): bool
    {
        return $plugin->id() === 'brain'
            && (class_exists('Brain\\Workflows\\Events\\Processing') || class_exists('Brain\\Actions\\Events\\Processing'));
    }

    private static function resolveId(LensPlugin|string $plugin): string
    {
        return strtolower($plugin instanceof LensPlugin ? $plugin->id() : $plugin);
    }
}
