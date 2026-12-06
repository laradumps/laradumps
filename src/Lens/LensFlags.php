<?php

declare(strict_types=1);

namespace LaraDumps\LaraDumps\Lens;

use Laravel\Pennant\Contracts\{CanListStoredFeatures, Driver};
use Laravel\Pennant\Feature;
use ReflectionProperty;

/**
 * In-memory Laravel Pennant feature flag simulator + on-demand flag catalog for Lens.
 * Overrides never write to the database; they live only for the current request via cookie.
 */
final class LensFlags
{
    /** @param  array<string, bool>  $overrides */
    public static function hook(array $overrides): void
    {
        if (! class_exists(Feature::class)) {
            return;
        }

        try {
            $store = Feature::store();
            if (! method_exists($store, 'getDriver')) {
                return;
            }

            $inner = $store->getDriver();
            if (! is_object($inner)) {
                return;
            }

            if (property_exists($inner, '__ldLensProxy')) {
                self::flushIfOverridden($store, $overrides);

                return;
            }

            if (! interface_exists(Driver::class) || ! interface_exists(CanListStoredFeatures::class) || ! $inner instanceof Driver) {
                return;
            }

            $prop = new ReflectionProperty($store, 'driver');
            $prop->setValue($store, new LensPennantDriverProxy($inner));

            self::flushIfOverridden($store, $overrides);
        } catch (\Throwable) {
        }
    }

    /** @return list<array{name: string, label: string, source: string, stored_active: bool|null}> */
    public static function catalog(): array
    {
        if (! class_exists(Feature::class)) {
            return [];
        }

        return LensFlagCatalog::build();
    }

    /** @param array<string, bool> $overrides */
    private static function flushIfOverridden(object $store, array $overrides): void
    {
        if ($overrides !== [] && method_exists($store, 'flushCache')) {
            $store->flushCache();
        }
    }
}
