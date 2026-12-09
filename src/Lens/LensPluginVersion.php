<?php

declare(strict_types=1);

namespace LaraDumps\LaraDumps\Lens;

final class LensPluginVersion
{
    public static function isCompatible(LensPlugin $plugin): bool
    {
        if (! $plugin instanceof LensVersionedPlugin) {
            return true;
        }

        return self::satisfiesApiRange($plugin->apiVersion(), Lens::API_VERSION);
    }

    public static function incompatibilityNotice(LensPlugin $plugin): ?string
    {
        if (! $plugin instanceof LensVersionedPlugin || self::isCompatible($plugin)) {
            return null;
        }

        return 'Requires Lens API '.$plugin->apiVersion().' (current v'.Lens::API_VERSION.').';
    }

    private static function satisfiesApiRange(string $range, int $current): bool
    {
        $clean = trim($range);
        if ($clean === '' || $clean === '*') {
            return true;
        }

        $parts = preg_split('/\s+/', $clean);
        if (! is_array($parts)) {
            return true;
        }

        foreach ($parts as $part) {
            if (! self::matchesConstraint($part, $current)) {
                return false;
            }
        }

        return true;
    }

    private static function matchesConstraint(string $constraint, int $current): bool
    {
        if (preg_match('/^(>=|<=|>|<|=|\^|~)?(\d+)/', $constraint, $m) !== 1) {
            return false;
        }

        $target = (int) $m[2];

        return match ($m[1]) {
            '>=' => $current >= $target,
            '<=' => $current <= $target,
            '>' => $current > $target,
            '<' => $current < $target,
            default => $current === $target,
        };
    }
}
