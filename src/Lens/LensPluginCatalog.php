<?php

declare(strict_types=1);

namespace LaraDumps\LaraDumps\Lens;

use Composer\InstalledVersions;
use LaraDumps\LaraDumpsCore\Actions\Config;

final class LensPluginCatalog
{
    /** @return list<array{id: string, label: string, description: string, official: bool, package: ?string, detects: list<string>, installed: bool, enabled: bool, active: bool, compatible: bool, config_key: string, notice: ?string}> */
    public static function state(): array
    {
        $list = [];
        foreach (LensPlugins::all() as $id => $plugin) {
            $compatible = LensPluginVersion::isCompatible($plugin);
            $installed = LensPlugins::isInstalled($plugin);
            $enabled = LensPlugins::isEnabled($plugin);
            $list[] = [
                'id' => $id,
                'label' => $plugin->label(),
                'description' => self::describe($id),
                'official' => self::isOfficial($id),
                'package' => null,
                'detects' => $plugin->detects(),
                'installed' => $installed,
                'enabled' => $enabled,
                'active' => $compatible && $installed && $enabled,
                'compatible' => $compatible,
                'config_key' => LensPlugins::configKey($id),
                'notice' => LensPluginVersion::incompatibilityNotice($plugin),
            ];
        }

        return $list;
    }

    /**
     * @param  list<array{id: string, label: string, description: string, package: string, detects: list<string>}>  $thirdPartyCatalog
     * @return list<array{id: string, label: string, description: string, official: bool, package: ?string, detects: list<string>, installed: bool, enabled: bool, active: bool, compatible: bool, config_key: string, notice: ?string}>
     */
    public static function merge(array $thirdPartyCatalog = []): array
    {
        $entries = self::state();
        $existingIds = array_column($entries, 'id');

        foreach ($thirdPartyCatalog as $item) {
            $id = strtolower($item['id']);
            if (in_array($id, $existingIds, true)) {
                continue;
            }

            $entries[] = [
                'id' => $id,
                'label' => $item['label'],
                'description' => $item['description'],
                'official' => false,
                'package' => $item['package'],
                'detects' => $item['detects'],
                'installed' => self::isPackageInstalled($item['package']),
                'enabled' => Config::lensObserver($id),
                'active' => false,
                'compatible' => true,
                'config_key' => LensPlugins::configKey($id),
                'notice' => null,
            ];
        }

        return $entries;
    }

    private static function isOfficial(string $id): bool
    {
        return in_array($id, [...LensPlugins::OFFICIAL, 'permissions'], true);
    }

    private static function isPackageInstalled(string $package): bool
    {
        if (LensPlugins::hasDetectOverride()) {
            return LensPlugins::runDetectOverride([$package]);
        }

        return $package !== '' && InstalledVersions::isInstalled($package);
    }

    private static function describe(string $id): string
    {
        return match ($id) {
            'brain' => 'Workflows, actions & tasks from r2luna/brain',
            'livewire' => 'Component state & updates (reload page after turning on)',
            'inertia' => 'Page visits, props & validation errors (reload page after turning on)',
            'permissions' => 'Denied gate checks, roles & permissions of the signed-in user',
            default => 'Custom Lens plugin',
        };
    }
}
