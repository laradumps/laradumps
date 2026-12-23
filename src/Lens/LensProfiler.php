<?php

declare(strict_types=1);

namespace LaraDumps\LaraDumps\Lens;

use Illuminate\Http\Request;
use LaraDumps\LaraDumps\Observers\ProfileObserver;
use LaraDumps\LaraDumps\Payloads\ProfilePayload;
use LaraDumps\LaraDumpsCore\Actions\Config;

final class LensProfiler
{
    private static bool $running = false;

    public static function wanted(): bool
    {
        return Lens::recordsTab('profiler')
            && Config::lensObserver('profiler')
            && (! Config::observer('profiler') || ! boolval(Config::get('app.observers.profiler.auto_middleware', false)));
    }

    public static function start(Request $request): void
    {
        self::$running = false;

        if (! self::wanted()) {
            return;
        }

        $observer = app(ProfileObserver::class);
        if ($observer->isActive()) {
            return;
        }

        $observer->start($request->method().' /'.ltrim($request->path(), '/'));
        self::$running = true;
    }

    public static function finalize(): void
    {
        if (self::$running) {
            app(ProfileObserver::class)->finalize();
        }
    }

    public static function flush(): void
    {
        if (! self::$running) {
            return;
        }

        self::$running = false;
        $observer = app(ProfileObserver::class);
        $observer->finalize();
        $data = $observer->buildData();

        if ($data !== []) {
            Lens::record(ProfilePayload::fromProfileData($data)->toArray());
        }
    }
}
