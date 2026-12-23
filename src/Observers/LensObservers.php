<?php

namespace LaraDumps\LaraDumps\Observers;

use LaraDumps\LaraDumps\Lens\Lens;

final class LensObservers
{
    private const array OBSERVERS = [
        CommandObserver::class,
        CacheObserver::class,
        GateObserver::class,
        HydrationObserver::class,
        EventObserver::class,
        ViewObserver::class,
        NotificationObserver::class,
        RouteInspectorObserver::class,
    ];

    public static function register(): void
    {
        if (! Lens::debug() && ! app()->runningUnitTests()) {
            return;
        }

        foreach (self::OBSERVERS as $observer) {
            app($observer)->register();
        }
    }
}
