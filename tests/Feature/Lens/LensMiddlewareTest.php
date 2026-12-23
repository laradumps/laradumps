<?php

use Illuminate\Http\{Request, Response};
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Config as LaravelConfig;
use LaraDumps\LaraDumps\LaraDumpsServiceProvider;
use LaraDumps\LaraDumps\Lens\{Lens, LensMiddleware, LensStore};
use LaraDumps\LaraDumps\Lens\LensPlugins;
use Symfony\Component\HttpFoundation\{Cookie, JsonResponse, RedirectResponse, StreamedResponse};

beforeEach(function () {
    LaravelConfig::set('app.key', 'base64:J25zZWRlc2VjdXJlMTIzNDU2Nzg5MDEyMzQ1Njc4OTA=');
    $this->tempDir = sys_get_temp_dir().'/laradumps_lens_mw_'.bin2hex(random_bytes(6));
    @mkdir($this->tempDir, 0700, true);
    LensStore::setStorageDir($this->tempDir);
});

afterEach(function () {
    if (is_dir($this->tempDir)) {
        $files = scandir($this->tempDir) ?: [];
        foreach ($files as $file) {
            if ($file !== '.' && $file !== '..') {
                @unlink($this->tempDir.'/'.$file);
            }
        }
        @rmdir($this->tempDir);
    }
    LensStore::setStorageDir(null);
    Lens::resetEnabledCache();
});

it('injects the page tagger and the loader on a valid HTML response and sets the browser cookie', function () {
    $middleware = new LensMiddleware();
    $request = Request::create('http://localhost/test', 'GET');

    $response = $middleware->handle($request, function ($req) {
        return new Response('<html><body><h1>Hello</h1></body></html>', 200, ['Content-Type' => 'text/html']);
    });

    $content = $response->getContent();
    expect($content)->toContain('/_laradumps/lens/loader.js')
        ->and($content)->toContain('data-page="')
        ->and($content)->toContain('data-token="')
        ->and($content)->toContain('data-summary=')
        ->and($response->headers->has('X-LaraDumps-Request'))->toBeTrue();

    $names = array_map(fn (Cookie $c) => $c->getName(), $response->headers->getCookies());
    expect($names)->toContain(Lens::BROWSER_COOKIE)
        ->and($names)->not->toContain('laradumps_lens_page')
        ->and(strpos($content, '/_laradumps/lens/page.js'))->toBeLessThan(strpos($content, '/_laradumps/lens/loader.js'))
        ->and($content)->toMatch('/<script src="[^"]*page\.js\?v=[^"]*" data-lens-page="[a-f0-9]{32}"><\/script>/');

    // Run terminate and verify store gets the record
    $middleware->terminate($request, $response);
    app()->terminate();

    preg_match('/data-page="([a-f0-9]{32})"/', $content, $match);
    $stored = LensStore::get($match[1]);
    expect($stored)->not->toBeNull()
        ->and($stored['requests'])->toHaveCount(1)
        ->and($stored['requests'][0]['kind'])->toBe('page')
        ->and($stored['requests'][0]['path'])->toBe('/test');
});

it('skips injection for non-injectable responses: redirect, json, streamed, non-html, body over 5mb, or missing </body>', function () {
    $middleware = new LensMiddleware();
    $request = Request::create('http://localhost/test', 'GET');

    // Redirect
    $redirect = new RedirectResponse('http://localhost/other', 302);
    expect($middleware->isInjectable($request, $redirect))->toBeFalse();

    // Json
    $json = new JsonResponse(['key' => 'val']);
    expect($middleware->isInjectable($request, $json))->toBeFalse();

    // Streamed
    $streamed = new StreamedResponse(function () {});
    expect($middleware->isInjectable($request, $streamed))->toBeFalse();

    // Plain text
    $text = new Response('Hello world', 200, ['Content-Type' => 'text/plain']);
    expect($middleware->isInjectable($request, $text))->toBeFalse();

    // Missing </body>
    $noBody = new Response('<div>No body tag</div>', 200, ['Content-Type' => 'text/html']);
    expect($middleware->isInjectable($request, $noBody))->toBeFalse();

    // Over 5 MB
    $largeHtml = '<html><body>'.str_repeat('X', 5242880 + 1).'</body></html>';
    $large = new Response($largeHtml, 200, ['Content-Type' => 'text/html']);
    expect($middleware->isInjectable($request, $large))->toBeFalse();
});

it('skips injection when request has skip headers', function () {
    $middleware = new LensMiddleware();
    $html = new Response('<html><body>Hi</body></html>', 200, ['Content-Type' => 'text/html']);

    $skipHeaders = [
        'X-Livewire' => 'true',
        'X-Inertia' => 'true',
        'HX-Request' => 'true',
        'Turbo-Frame' => 'main',
        'X-Requested-With' => 'XMLHttpRequest',
        'Purpose' => 'prefetch',
        'Sec-Purpose' => 'prefetch',
    ];

    foreach ($skipHeaders as $header => $val) {
        $req = Request::create('http://localhost/test', 'GET', [], [], [], ['HTTP_'.str_replace('-', '_', strtoupper($header)) => $val]);
        expect($middleware->isInjectable($req, $html))->toBeFalse();
    }
});

it('skips injection on strict CSP with strict-dynamic and no nonce, but allows self without strict-dynamic', function () {
    $middleware = new LensMiddleware();
    $req = Request::create('http://localhost/test', 'GET');

    // strict-dynamic without nonce -> false
    $strictCsp = new Response('<html><body>Hi</body></html>', 200, [
        'Content-Type' => 'text/html',
        'Content-Security-Policy' => "script-src 'strict-dynamic'",
    ]);
    expect($middleware->isInjectable($req, $strictCsp))->toBeFalse();

    // script-src 'self' -> true
    $selfCsp = new Response('<html><body>Hi</body></html>', 200, [
        'Content-Type' => 'text/html',
        'Content-Security-Policy' => "script-src 'self'",
    ]);
    expect($middleware->isInjectable($req, $selfCsp))->toBeTrue();
});

it('injects when the CSP does not restrict scripts, like frame-ancestors alone', function () {
    $response = new Response('<html><body>Hi</body></html>', 200, [
        'Content-Type' => 'text/html',
        'Content-Security-Policy' => "frame-ancestors 'none'",
    ]);

    expect((new LensMiddleware())->isInjectable(Request::create('http://localhost/test', 'GET'), $response))->toBeTrue();
});

it('records nothing while paused from the pill, but still injects the pill so it can resume', function () {
    $request = Request::create('http://localhost/test', 'GET', cookies: [Lens::PAUSE_COOKIE => '1']);
    $recording = null;

    $response = (new LensMiddleware())->handle($request, function () use (&$recording) {
        $recording = Lens::recording();

        return new Response('<html><body></body></html>', 200, ['Content-Type' => 'text/html']);
    });

    expect($recording)->toBeFalse()
        ->and($response->getContent())->toContain('/_laradumps/lens/loader.js')
        ->and($response->getContent())->toContain('&quot;paused&quot;:true');
});

it('skips what the tabs paused in the drawer show, and keeps recording the rest', function () {
    $request = Request::create('http://localhost/api', 'GET', cookies: [Lens::MUTE_COOKIE => 'queries,logs,jobs,unknown']);
    $request->headers->set('X-Requested-With', 'XMLHttpRequest');

    (new LensMiddleware())->handle($request, function () {
        Lens::record(['id' => 'q1', 'type' => 'queries', 'body' => []]);
        Lens::record(['id' => 'l1', 'type' => 'log_application', 'body' => []]);
        Lens::record(['id' => 'j1', 'type' => 'jobs', 'body' => []]);
        Lens::record(['id' => 'd1', 'type' => 'dump', 'body' => []]);

        return new JsonResponse([]);
    });

    expect(array_column(Lens::end()['payloads'], 'id'))->toBe(['d1']);
});

it('records an XHR on the page its tab sends, with the summary for the pill', function () {
    $tabPage = str_repeat('a', 32);
    $xhr = function (array $cookies = []) use ($tabPage) {
        $request = Request::create('http://localhost/api', 'GET', cookies: $cookies);
        $request->headers->set('X-Requested-With', 'XMLHttpRequest');
        $request->headers->set('X-LaraDumps-Page', $tabPage);

        return $request;
    };
    $next = function () {
        Lens::record(['id' => 'q1', 'type' => 'queries', 'body' => ['sql' => 'select 1']]);

        return new JsonResponse([]);
    };

    $recorded = (new LensMiddleware())->handle($xhr(), $next);
    $pending = Lens::end();
    $paused = (new LensMiddleware())->handle($xhr([Lens::PAUSE_COOKIE => '1']), $next);

    expect($pending['page'])->toBe($tabPage)
        ->and(json_decode((string) $recorded->headers->get('X-LaraDumps-Summary'), true))->toMatchArray(['queries' => 1, 'dumps' => 0])
        ->and($paused->headers->has('X-LaraDumps-Summary'))->toBeFalse();
});

it('leaves Debugbar, Boost, Horizon and Telescope endpoints alone, so they never tag a response the drawer refetches on', function (string $path) {
    LaravelConfig::set('debugbar.route_prefix', '_debugbar');
    LaravelConfig::set('horizon.path', 'admin/horizon');
    $recording = null;

    $response = (new LensMiddleware())->handle(Request::create('http://localhost/'.$path, 'GET'), function () use (&$recording) {
        $recording = Lens::recording();

        return new JsonResponse([]);
    });

    expect($recording)->toBeFalse()
        ->and($response->headers->has('X-LaraDumps-Request'))->toBeFalse();
})->with(['_debugbar/open', '_boost/browser-logs', 'admin/horizon', 'admin/horizon/api/jobs/pending', 'telescope/requests']);

it('adds the Lens routes to the Debugbar and Telescope ignore lists once', function () {
    LaravelConfig::set('debugbar.except', ['telescope*']);
    LaravelConfig::set('telescope.ignore_paths', ['nova-api*']);
    $provider = new LaraDumpsServiceProvider(app());

    $provider->hideLensFromDebugTools();
    $provider->hideLensFromDebugTools();

    expect(config('debugbar.except'))->toBe(['telescope*', '_laradumps*'])
        ->and(config('telescope.ignore_paths'))->toBe(['nova-api*', '_laradumps*']);
});

it('records the route pattern, its action and whether the run is the first on this commit', function () {
    $run = function () {
        $middleware = new LensMiddleware();
        $request = Request::create('http://localhost/orders/12', 'GET');
        $route = new Route('GET', 'orders/{order}', ['uses' => 'App\Http\Controllers\OrderController@show', 'controller' => 'App\Http\Controllers\OrderController@show']);
        $request->setRouteResolver(fn () => $route->bind($request));

        $response = $middleware->handle($request, fn () => new Response('<html><body></body></html>', 200, ['Content-Type' => 'text/html']));
        $middleware->terminate($request, $response);
        app()->terminate();

        preg_match('/data-page="([a-f0-9]{32})"/', (string) $response->getContent(), $match);

        return LensStore::get($match[1])['requests'][0];
    };

    $first = $run();
    $second = $run();

    expect($first['route_uri'])->toBe('orders/{order}')
        ->and($first['action'])->toBe('App\Http\Controllers\OrderController@show')
        ->and($first)->toHaveKey('git')
        ->and($first['cold'])->toBeTrue()
        ->and($second['cold'])->toBeFalse();
});

it('stores a request without a Lens page, like an API call, as a backend record', function () {
    $middleware = new LensMiddleware();
    $request = Request::create('http://localhost/api/orders', 'GET');

    $response = $middleware->handle($request, fn () => new JsonResponse(['ok' => true]));
    $middleware->terminate($request, $response);
    app()->terminate();

    $records = LensStore::backend();

    expect($records)->toHaveCount(1)
        ->and($records[0])->toMatchArray(['method' => 'GET', 'path' => '/api/orders', 'status' => 200])
        ->and($response->headers->get('X-LaraDumps-Lens'))->toBe('http://localhost/_laradumps/lens/tab#request='.$records[0]['id']);
});

it('does not store asset responses without payloads as requests', function () {
    $middleware = new LensMiddleware();
    $request = Request::create('http://localhost/pkg/assets/app.js', 'GET');

    $response = $middleware->handle($request, fn () => new Response('x', 200, ['Content-Type' => 'application/javascript']));
    $middleware->terminate($request, $response);
    app()->terminate();

    expect(LensStore::backend())->toBeEmpty();
});

it('signs the page token for this browser and keeps its browser cookie', function () {
    $middleware = new LensMiddleware();
    $html = fn () => new Response('<html><body></body></html>', 200, ['Content-Type' => 'text/html']);

    $firstRequest = Request::create('http://localhost/a', 'GET');
    $first = $middleware->handle($firstRequest, $html);
    $middleware->terminate($firstRequest, $first);
    $browser = collect($first->headers->getCookies())->first(fn ($c) => $c->getName() === Lens::BROWSER_COOKIE);
    expect($browser)->not->toBeNull()
        ->and($browser->isHttpOnly())->toBeTrue()
        ->and($browser->getValue())->toMatch('/^[a-f0-9]{32}$/');

    preg_match('/data-page="([a-f0-9]{32})".*data-token="([a-f0-9]{64})"/s', (string) $first->getContent(), $m);
    expect($m[2])->toBe(Lens::token($m[1], $browser->getValue()));

    $againRequest = Request::create('http://localhost/b', 'GET', cookies: [Lens::BROWSER_COOKIE => LENS_BROWSER]);
    $again = $middleware->handle($againRequest, $html);
    $middleware->terminate($againRequest, $again);
    $kept = collect($again->headers->getCookies())->first(fn ($c) => $c->getName() === Lens::BROWSER_COOKIE);
    expect($kept->getValue())->toBe(LENS_BROWSER);
    Lens::end();
});

it('adds the Livewire plugin only to Livewire pages and only with lens.observers.livewire on', function () {
    LensPlugins::detectUsing(fn () => true);
    $page = fn (string $body) => fn () => new Response('<html><head></head><body>'.$body.'</body></html>', 200, ['Content-Type' => 'text/html']);
    $render = function (string $body) use ($page) {
        $content = (new LensMiddleware())->handle(Request::create('http://localhost/test', 'GET'), $page($body))->getContent();
        Lens::end();

        return $content;
    };
    $livewire = '<div wire:snapshot="{}" wire:id="a1"></div>';

    [$on, $plain] = withLensYaml('    livewire: true', fn () => [$render($livewire), $render('<p>no components</p>')]);
    $off = withLensYaml('    livewire: false', fn () => $render($livewire));

    expect($on)->toContain('/_laradumps/lens/livewire.js?v=')
        ->and($plain)->not->toContain('livewire.js')
        ->and($off)->not->toContain('livewire.js')
        ->and($off)->toContain('/_laradumps/lens/loader.js');
});

it('adds the Inertia plugin only to Inertia pages, on by default and off with lens.observers.inertia false', function () {
    LensPlugins::detectUsing(fn () => true);
    $render = function (string $body): string {
        $page = fn () => new Response('<html><head></head><body>'.$body.'</body></html>', 200, ['Content-Type' => 'text/html']);
        $content = (new LensMiddleware())->handle(Request::create('http://localhost/test', 'GET'), $page)->getContent();
        Lens::end();

        return $content;
    };
    $attribute = '<div id="app" data-page="{&quot;component&quot;:&quot;Home&quot;}"></div>';
    $script = '<script data-page="app" type="application/json">{"component":"Home","props":{}}</script><div id="app"></div>';

    [$absent, $tag, $plain] = withLensYaml('    livewire: true', fn () => [$render($attribute), $render($script), $render('<p>plain</p>')]);
    $off = withLensYaml('    inertia: false', fn () => $render($attribute));

    expect($absent)->toMatch('#<script src="[^"]*/_laradumps/lens/inertia\.js\?v=[^"]+" defer>#')
        ->and($tag)->toContain('/_laradumps/lens/inertia.js?v=')
        ->and($plain)->not->toContain('inertia.js')
        ->and($off)->not->toContain('inertia.js');
});

it('differentiates ajax (xhr), fetch, api, and asset requests in kindOf', function () {
    $middleware = new LensMiddleware();

    $run = function (Request $request, callable $respond) use ($middleware): void {
        $response = $middleware->handle($request, $respond);
        $middleware->terminate($request, $response);
        app()->terminate();
    };

    $run(
        Request::create('http://localhost/api/users', 'GET', server: ['HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest']),
        fn () => new JsonResponse(['ok' => true])
    );
    $run(
        Request::create('http://localhost/api/users', 'GET', server: ['HTTP_SEC_FETCH_DEST' => 'empty']),
        fn () => new JsonResponse(['ok' => true])
    );
    $run(
        Request::create('http://localhost/api/users', 'GET', server: ['HTTP_USER_AGENT' => 'curl/8.7.1']),
        fn () => new JsonResponse(['ok' => true])
    );
    $run(
        Request::create('http://localhost/api/users', 'POST', server: ['HTTP_USER_AGENT' => 'Mozilla/5.0 (Macintosh)']),
        fn () => new JsonResponse(['ok' => true])
    );
    $run(
        Request::create('http://localhost/build/assets/app.js', 'GET'),
        function () {
            Lens::record(['id' => 'asset_payload', 'type' => 'dump', 'body' => []]);

            return new Response('console.log(1)', 200, ['Content-Type' => 'application/javascript']);
        }
    );

    $records = LensStore::backend();

    expect(array_column($records, 'kind'))->toBe(['ajax', 'fetch', 'api', 'ajax', 'asset']);
});

it('leaves host response status, markup, headers, and app cookies intact', function () {
    $middleware = new LensMiddleware();
    $hostBody = '<html><body><main data-app="1">Order summary</main></body></html>';
    $request = Request::create('http://localhost/checkout', 'GET');

    $activeResponse = $middleware->handle($request, function () use ($hostBody) {
        $res = new Response($hostBody, 201, ['Content-Type' => 'text/html', 'X-App' => 'checkout', 'Server-Timing' => 'app;dur=4.2']);
        $res->headers->setCookie(new Cookie('app_session', 'secret_val', httpOnly: true));

        return $res;
    });
    $middleware->terminate($request, $activeResponse);
    app()->terminate();

    $cookieValues = [];
    foreach ($activeResponse->headers->getCookies() as $cookie) {
        $cookieValues[$cookie->getName()] = $cookie->getValue();
    }

    expect($activeResponse->getStatusCode())->toBe(201)
        ->and($activeResponse->headers->get('X-App'))->toBe('checkout')
        ->and($activeResponse->headers->get('Server-Timing'))->toBe('app;dur=4.2')
        ->and($activeResponse->getContent())->toContain('<main data-app="1">Order summary</main>')
        ->and($cookieValues['app_session'] ?? null)->toBe('secret_val');

    $disallowedRequest = Request::create('https://example.com/checkout', 'GET', server: ['REMOTE_ADDR' => '203.0.113.10']);
    $untouched = $middleware->handle($disallowedRequest, fn () => new Response($hostBody, 200, ['Content-Type' => 'text/html', 'X-App' => 'checkout']));

    expect($untouched->getContent())->toBe($hostBody)
        ->and($untouched->headers->has('X-LaraDumps-Request'))->toBeFalse()
        ->and($untouched->headers->getCookies())->toBeEmpty();
});

it('sets Server-Timing with full time since app start when the response does not send one', function () {
    Lens::setAppStart(microtime(true) - 0.05);
    Lens::markOctane(false);

    try {
        $middleware = new LensMiddleware();
        $request = Request::create('http://localhost/dashboard', 'GET');
        $response = $middleware->handle($request, fn () => new Response('<html><body>ok</body></html>', 200, ['Content-Type' => 'text/html']));

        $header = $response->headers->get('Server-Timing');
        expect($header)->toMatch('/^app;dur=\d+\.\d{2};desc="Laravel", lens;dur=\d+\.\d{2};desc="LaraDumps Lens"$/');
        preg_match('/app;dur=(\d+\.\d+)/', (string) $header, $matches);
        expect((float) $matches[1])->toBeGreaterThanOrEqual(45.0);
    } finally {
        Lens::setAppStart(null);
        Lens::markOctane(false);
    }
});

it('gives screen adapters the request and the response', function () {
    $seen = [];
    Lens::extend('ctx', function ($screen, $request, $response) use (&$seen) {
        $seen[] = [$request?->getPathInfo(), $response?->getStatusCode(), $screen->request() === $request, $screen->response() === $response];
        $screen->kv(['A' => 1]);
    });

    try {
        $middleware = new LensMiddleware();
        $html = Request::create('http://localhost/page', 'GET');
        $middleware->handle($html, fn () => new Response('<html><body></body></html>', 200, ['Content-Type' => 'text/html']));
        Lens::end();

        $json = Request::create('http://localhost/api', 'GET');
        $middleware->handle($json, fn () => new JsonResponse(['ok' => true], 201));
        Lens::end();

        Lens::begin('req_console');
        Lens::end();
    } finally {
        Lens::resetAdapters();
    }

    expect($seen)->toBe([
        ['/page', 200, true, true],
        ['/api', 201, true, true],
        [null, null, true, true],
    ]);
});

it('never touches an HTML file sent as a download', function (string $disposition) {
    $html = '<html><body><h1>Report</h1></body></html>';
    $headers = ['Content-Type' => 'text/html', 'Content-Disposition' => $disposition];

    $response = (new LensMiddleware())->handle(Request::create('http://localhost/report'), fn () => new Response($html, 200, $headers));

    expect($response->getContent())->toBe($html);
})->with(['attachment; filename="report.html"', 'Attachment']);

it('keeps the text of the queries past the limit out of the summary header and tag', function (array $headers, Closure $sent) {
    $sql = 'select * from orders where note = ?';
    $request = Request::create('http://localhost/orders');
    $request->headers->add($headers);

    $response = (new LensMiddleware())->handle($request, function () use ($sql) {
        foreach (range(1, 60) as $number) {
            Lens::overflow('queries', $number, $sql);
        }

        return new Response('<html><body>ok</body></html>', 200, ['Content-Type' => 'text/html']);
    });

    expect(Lens::summary()['overflow_shapes'])->not->toBeEmpty()
        ->and($sent($response))->toContain('query_ms')->not->toContain('select * from orders');
})->with([
    'header' => [['X-LaraDumps-Page' => str_repeat('a', 32), 'X-Requested-With' => 'XMLHttpRequest'], fn (Response $response) => (string) $response->headers->get('X-LaraDumps-Summary')],
    'tag' => [[], fn (Response $response) => (string) $response->getContent()],
]);
