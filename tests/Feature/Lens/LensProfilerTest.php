<?php

use Illuminate\Http\{Request, Response};
use Illuminate\Support\Facades\Config as LaravelConfig;
use LaraDumps\LaraDumps\Lens\{Lens, LensMiddleware, LensProfiler, LensStore, LensYamlObservers};
use LaraDumps\LaraDumps\Observers\ProfileObserver;
use LaraDumps\LaraDumps\Profile\ProfileManager;
use LaraDumps\LaraDumpsCore\Actions\Config;
use LaraDumps\LaraDumpsCore\Dispatcher\Capture;

beforeEach(function () {
    LaravelConfig::set('app.key', 'base64:J25zZWRlc2VjdXJlMTIzNDU2Nzg5MDEyMzQ1Njc4OTA=');
    $this->tempDir = sys_get_temp_dir().'/laradumps_lens_profiler_'.bin2hex(random_bytes(6));
    @mkdir($this->tempDir, 0700, true);
    LensStore::setStorageDir($this->tempDir);
    Config::sendInTests(true);
    Config::set('lens.observers.profiler', true);
});

afterEach(function () {
    Config::set('lens.observers.profiler', false);
    Config::sendInTests(false);
    app(ProfileObserver::class)->getManager()->clear();
    LensStore::setStorageDir(null);
    Lens::resetEnabledCache();
    foreach (glob($this->tempDir.'/*') ?: [] as $file) {
        @unlink($file);
    }
    @rmdir($this->tempDir);
});

function lensProfilerRequest(Closure $controller): array
{
    $middleware = new LensMiddleware();
    $request = Request::create('http://localhost/orders', 'GET');
    $response = $middleware->handle($request, $controller);
    $middleware->terminate($request, $response);
    app()->terminate();

    preg_match('/data-page="([a-f0-9]{32})"/', (string) $response->getContent(), $match);

    return LensStore::get($match[1])['requests'][0];
}

it('routes profiler payloads to their own tab and exposes the Settings toggle', function () {
    expect(Lens::tabOf('profiler'))->toBe('profiler')
        ->and(Lens::TABS)->toContain('profiler')
        ->and(LensYamlObservers::KEYS)->toContain('profiler')
        ->and(LensYamlObservers::state()['profiler'])->toBeTrue();
});

it('profiles the request for the Lens without sending it to the desktop app', function () {
    $sinks = new ReflectionProperty(Capture::class, 'sinks');
    $before = $sinks->getValue();
    $sent = [];
    Capture::addSink(function (array $item) use (&$sent): void {
        $sent[] = $item['type'] ?? null;
    }, 'lens-profiler-test');

    try {
        $record = lensProfilerRequest(function () {
            usleep(2000);

            return new Response('<html><body>ok</body></html>', 200, ['Content-Type' => 'text/html']);
        });
    } finally {
        $sinks->setValue(null, $before);
    }

    $profiles = array_values(array_filter($record['payloads'], fn (array $p) => $p['type'] === 'profiler'));

    expect($profiles)->toHaveCount(1)
        ->and($profiles[0]['body']['label'])->toBe('GET /orders')
        ->and($profiles[0]['body']['entries'][0]['name'])->toBe('app(start)')
        ->and($profiles[0]['body']['total_duration_ms'])->toBeGreaterThanOrEqual(2.0)
        ->and($profiles[0]['body']['wall_duration_ms'])->toBeGreaterThanOrEqual($profiles[0]['body']['total_duration_ms'])
        ->and($profiles[0]['body']['overhead_ms'])->toBeGreaterThanOrEqual(0.0)
        ->and($record['summary']['counts']['profiler'] ?? 0)->toBe(1)
        ->and($sent)->not->toContain('profiler')
        ->and(app(ProfileObserver::class)->isActive())->toBeFalse();
});

it('does nothing while the Lens toggle is off or the tab is muted', function () {
    Config::set('lens.observers.profiler', false);
    Lens::begin('req_off');
    expect(LensProfiler::wanted())->toBeFalse();

    Config::set('lens.observers.profiler', true);
    Lens::begin('req_muted', muted: ['profiler']);
    expect(LensProfiler::wanted())->toBeFalse();

    Lens::begin('req_on');
    expect(LensProfiler::wanted())->toBeTrue();
});

it('leaves the app profiler alone when it already profiles every request', function () {
    Config::set('app.observers.profiler.enabled', true);
    Config::set('app.observers.profiler.auto_middleware', true);

    try {
        Lens::begin('req_app_profiler');
        expect(LensProfiler::wanted())->toBeFalse();
    } finally {
        Config::set('app.observers.profiler.enabled', false);
        Config::set('app.observers.profiler.auto_middleware', false);
    }
});

it('keeps an active manual profile instead of replacing it', function () {
    Lens::begin('req_manual');
    $observer = app(ProfileObserver::class);
    $observer->start('manual');

    LensProfiler::start(Request::create('http://localhost/x'));
    LensProfiler::flush();

    expect($observer->getManager()->getLabel())->toBe('manual')
        ->and($observer->isActive())->toBeTrue()
        ->and(array_column(Lens::end()['payloads'], 'type'))->not->toContain('profiler');
});

it('does not count the Lens own time in the profile', function () {
    Lens::begin('req_overhead');
    $manager = new ProfileManager();
    $manager->start();

    usleep(30_000);
    Lens::addOverhead(20_000_000);
    $elapsed = $manager->getElapsedMs();
    $manager->finalize();
    Lens::addOverhead(50_000_000);
    $data = $manager->getProfileData();

    expect($data['overhead_ms'])->toBeGreaterThanOrEqual(20.0)->toBeLessThan(21.0)
        ->and($data['total_duration_ms'])->toBeLessThan($data['wall_duration_ms'] - 19.9)
        ->and($elapsed)->toBeLessThan($data['wall_duration_ms'] - 19.9);
});
