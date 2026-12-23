<?php

use Illuminate\Auth\GenericUser;
use Illuminate\Http\{Request, Response};
use Illuminate\Support\Facades\{Auth, Config, Route};
use LaraDumps\LaraDumps\Lens\{Lens, LensMiddleware, LensRecordBuilder, LensStore, LensWatchFeed};
use LaraDumps\LaraDumps\Observers\{EventObserver, HydrationObserver, LensObservers};

function lensAuth(): ?array
{
    return (new ReflectionMethod(LensRecordBuilder::class, 'authInfo'))->invoke(null);
}

it('shows the user the request already loaded and never looks one up itself', function () {
    $lookups = 0;
    Auth::viaRequest('counted', function () use (&$lookups) {
        $lookups++;

        return new GenericUser(['id' => 7, 'email' => 'ana@example.com']);
    });
    Config::set('auth.guards.counted', ['driver' => 'counted']);
    Config::set('auth.defaults.guard', 'counted');

    $before = lensAuth();
    Auth::user();
    $after = lensAuth();

    expect($before)->toBeNull()
        ->and($lookups)->toBe(1)
        ->and($after)->toMatchArray(['id' => 7, 'label' => 'ana@example.com']);
});

it('measures the memory of each request, not the highest of the process', function () {
    $big = str_repeat('x', 60 * 1024 * 1024);
    unset($big);
    $peak = memory_get_peak_usage();

    Lens::begin('0123456789abcdef');
    $request = memory_get_peak_usage();
    Lens::end();

    expect($request)->toBeLessThan($peak - 40 * 1024 * 1024);
});

it('answers its own routes when the app cached its routes without them', function () {
    Route::get('/orders', fn () => 'orders');
    $routes = app('router')->getRoutes();
    $routes->refreshNameLookups();
    app('router')->setCompiledRoutes($routes->compile());
    $lens = Request::create('/_laradumps/lens/loader.js', 'GET', server: ['REMOTE_ADDR' => '127.0.0.1']);
    $matches = fn (): bool => rescue(fn () => str_contains(app('router')->getRoutes()->match($lens)->uri(), '_laradumps'), false, false);
    $before = $matches();

    app()->instance('routes.cached', true);
    (new LensMiddleware())->handle($lens, fn () => new Response('ok'));

    expect($before)->toBeFalse()
        ->and($matches())->toBeTrue()
        ->and(app('router')->getRoutes()->match(Request::create('/orders'))->uri())->toBe('orders');
});

it('reads the store again only when a record was written', function () {
    $dir = sys_get_temp_dir().'/laradumps_lens_signature_'.bin2hex(random_bytes(6));
    @mkdir($dir, 0700, true);
    LensStore::setStorageDir($dir);

    $signature = '-';
    $first = LensWatchFeed::changed($signature);
    $idle = LensWatchFeed::changed($signature);
    LensStore::appendBackend(['id' => 'one', 'started_at' => 1.0, 'payloads' => []]);
    $written = LensWatchFeed::changed($signature);
    LensStore::appendBackend(['id' => 'two', 'started_at' => 2.0, 'payloads' => []]);
    $again = LensWatchFeed::changed($signature);
    $quiet = LensWatchFeed::changed($signature);

    array_map(unlink(...), glob($dir.'/*') ?: []);
    @unlink($dir.'/.lock');
    LensStore::setStorageDir(null);

    expect([$first, $idle, $written, $again, $quiet])->toBe([true, false, true, true, false]);
});

it('registers the observers only Lens reads when debug is on, and never in production', function (bool $debug, int $times) {
    $registered = new ArrayObject();
    $spy = fn (string $class) => app()->instance($class, new class($class, $registered)
    {
        public function __construct(private string $class, private ArrayObject $registered) {}

        public function register(): void
        {
            $this->registered[] = $this->class;
        }
    });
    $spy(EventObserver::class);
    $spy(HydrationObserver::class);
    Config::set('app.debug', $debug);
    $env = app()['env'];
    app()['env'] = $debug ? 'local' : 'production';

    LensObservers::register();
    app()['env'] = $env;

    expect($registered)->toHaveCount($times);
})->with(['debug on' => [true, 2], 'production' => [false, 0]]);
