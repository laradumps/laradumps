<?php

declare(strict_types=1);

namespace LaraDumps\LaraDumps\Lens;

use Composer\InstalledVersions;

final class LensUpdates
{
    public const array PACKAGES = ['laradumps/laradumps', 'laradumps/laradumps-core'];

    public const int CACHE_SECONDS = 21600;

    /** @var null|array<string, array{0: string, 1: ?string}> */
    private static ?array $installedOverride = null;

    /**
     * @api
     *
     * @param  null|array<string, array{0: string, 1: ?string}>  $installed
     */
    public static function installedUsing(?array $installed): void
    {
        self::$installedOverride = $installed;
    }

    public static function command(): string
    {
        return 'composer update '.implode(' ', self::PACKAGES).' -W';
    }

    /**
     * @return array{available: bool, command: string, checked_at: int, packages: list<array{name: string, installed: string, installed_ref: ?string, latest: ?string, latest_ref: ?string, behind: bool}>}
     */
    public static function check(bool $fresh = false): array
    {
        $installed = self::installed();
        $cache = self::readJson(self::path('updates.json'));
        $checkedAt = $cache['checked_at'] ?? 0;

        if (! $fresh && ($cache['installed'] ?? null) === $installed && is_int($checkedAt) && $checkedAt > time() - self::CACHE_SECONDS && is_array($cache['packages'] ?? null)) {
            /** @var list<array{name: string, installed: string, installed_ref: ?string, latest: ?string, latest_ref: ?string, behind: bool}> $packages */
            $packages = $cache['packages'];

            return self::report($packages, $checkedAt);
        }

        $packages = [];
        foreach ($installed as $name => [$version, $reference]) {
            $packages[] = self::compare($name, $version, $reference);
        }

        @file_put_contents(self::path('updates.json'), (string) json_encode(['installed' => $installed, 'checked_at' => time(), 'packages' => $packages]), LOCK_EX);

        return self::report($packages, time());
    }

    /** @return array<mixed> */
    public static function readJson(string $file): array
    {
        $content = @file_get_contents($file);
        $decoded = is_string($content) ? json_decode($content, true) : null;

        return is_array($decoded) ? $decoded : [];
    }

    public static function path(string $file): string
    {
        return LensStore::directory().DIRECTORY_SEPARATOR.$file;
    }

    /** @return array<string, array{0: string, 1: ?string}> */
    private static function installed(): array
    {
        if (self::$installedOverride !== null) {
            return self::$installedOverride;
        }

        $installed = [];
        foreach (self::PACKAGES as $name) {
            if (class_exists(InstalledVersions::class) && InstalledVersions::isInstalled($name)) {
                $installed[$name] = [(string) InstalledVersions::getPrettyVersion($name), InstalledVersions::getReference($name)];
            }
        }

        return $installed;
    }

    /** @return array{name: string, installed: string, installed_ref: ?string, latest: ?string, latest_ref: ?string, behind: bool} */
    private static function compare(string $name, string $version, ?string $reference): array
    {
        [$latest, $latestRef] = LensPackagist::latest($name, $version);
        $dev = str_ends_with($version, '-dev') || str_starts_with($version, 'dev-');

        $behind = $dev
            ? $latestRef !== null && $reference !== null && $latestRef !== $reference
            : $latest !== null && version_compare(ltrim($latest, 'v'), ltrim($version, 'v'), '>');

        return ['name' => $name, 'installed' => $version, 'installed_ref' => $reference, 'latest' => $latest, 'latest_ref' => $latestRef, 'behind' => $behind];
    }

    /**
     * @param  list<array{name: string, installed: string, installed_ref: ?string, latest: ?string, latest_ref: ?string, behind: bool}>  $packages
     * @return array{available: bool, command: string, checked_at: int, packages: list<array{name: string, installed: string, installed_ref: ?string, latest: ?string, latest_ref: ?string, behind: bool}>}
     */
    private static function report(array $packages, int $checkedAt): array
    {
        return [
            'available' => in_array(true, array_column($packages, 'behind'), true),
            'command' => self::command(),
            'checked_at' => $checkedAt,
            'packages' => $packages,
        ];
    }
}
