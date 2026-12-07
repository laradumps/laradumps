<?php

use Illuminate\Http\{JsonResponse, RedirectResponse, Request, Response};
use Illuminate\Support\Facades\Config as LaravelConfig;
use LaraDumps\LaraDumps\LaraDumpsServiceProvider;
use LaraDumps\LaraDumps\Lens\{Lens, LensMiddleware, LensStore};

beforeEach(function () {
    LaravelConfig::set('app.key', 'base64:J25zZWRlc2VjdXJlMTIzNDU2Nzg5MDEyMzQ1Njc4OTA=');
    $this->tempDir = sys_get_temp_dir().'/laradumps_lens_tabs_'.bin2hex(random_bytes(6));
    @mkdir($this->tempDir, 0700, true);
    LensStore::setStorageDir($this->tempDir);
    $this->browser = LENS_BROWSER;
    (new LaraDumpsServiceProvider(app()))->registerLensRoutes();

    $this->visit = function (string $uri, array $server, Closure $respond, ?string $page = null): mixed {
        $request = Request::create('http://localhost'.$uri, 'GET', cookies: [Lens::BROWSER_COOKIE => $this->browser], server: $server);
        if ($page !== null) {
            $request->headers->set('X-LaraDumps-Page', $page);
        }

        $middleware = new LensMiddleware();
        $response = $middleware->handle($request, $respond);
        $middleware->terminate($request, $response);
        app()->terminate();
        (fn () => $this->terminatingCallbacks = [])->call(app());

        return $response;
    };

    $this->open = function (string $uri): string {
        $html = fn () => new Response('<html><head></head><body>ok</body></html>', 200, ['Content-Type' => 'text/html']);
        $response = ($this->visit)($uri, ['HTTP_SEC_FETCH_MODE' => 'navigate', 'HTTP_ACCEPT' => 'text/html'], $html);
        preg_match('/data-page="([a-f0-9]{32})"/', (string) $response->getContent(), $match);

        return $match[1];
    };

    $this->paths = fn (string $page): array => array_column(LensStore::get($page)['requests'] ?? [], 'path');

    $this->read = function (string $page, string $left = ''): array {
        $token = Lens::token($page, LENS_BROWSER);

        return array_column($this->withCredentials()
            ->withUnencryptedCookie(Lens::BROWSER_COOKIE, LENS_BROWSER)
            ->getJson('/_laradumps/lens/pages/'.$page.'?token='.$token.'&light=1&left='.urlencode($left))
            ->assertOk()
            ->json('requests'), 'path');
    };
});

afterEach(function () {
    foreach (scandir($this->tempDir) ?: [] as $file) {
        if ($file !== '.' && $file !== '..') {
            @unlink($this->tempDir.'/'.$file);
        }
    }
    @rmdir($this->tempDir);
    LensStore::setStorageDir(null);
    Lens::resetEnabledCache();
});

it('keeps each tab to its own requests when two tabs of one browser call and reload into the same page at once', function () {
    $tabA = ($this->open)('/dashboard?session=a');
    $tabB = ($this->open)('/dashboard?session=b');
    $json = fn () => new JsonResponse([]);

    ($this->visit)('/simon/v3/sessions', ['HTTP_SEC_FETCH_MODE' => 'cors'], $json, $tabA);
    ($this->visit)('/content-delivery/engagement', ['HTTP_SEC_FETCH_MODE' => 'no-cors', 'HTTP_REFERER' => 'http://localhost/dashboard?session=a'], $json);

    $navigate = ['HTTP_SEC_FETCH_MODE' => 'navigate', 'HTTP_ACCEPT' => 'text/html'];
    ($this->visit)('/simon?session=a', $navigate, fn () => new RedirectResponse('http://localhost/simon/new'));
    ($this->visit)('/simon?session=b', $navigate, fn () => new RedirectResponse('http://localhost/simon/new'));
    ($this->visit)('/simon/new', $navigate, fn () => new RedirectResponse('http://localhost/dashboard?ask-simon-new=true'));
    ($this->visit)('/simon/new', $navigate, fn () => new RedirectResponse('http://localhost/dashboard?ask-simon-new=true'));
    $reloadedA = ($this->open)('/dashboard?ask-simon-new=true');
    $reloadedB = ($this->open)('/dashboard?ask-simon-new=true');

    expect(($this->read)($tabA))->toBe(['/dashboard?session=a', '/simon/v3/sessions', '/content-delivery/engagement'])
        ->and(($this->read)($tabB))->toBe(['/dashboard?session=b'])
        ->and(($this->read)($reloadedB, '/simon?session=b'))->toBe(['/simon?session=b', '/simon/new', '/dashboard?ask-simon-new=true'])
        ->and(($this->read)($reloadedA, '/simon?session=a'))->toBe(['/simon?session=a', '/simon/new', '/dashboard?ask-simon-new=true']);
});

it('gives a beacon to the live tab of a URL once the tab that reloaded it marks its old page gone', function () {
    $old = ($this->open)('/feed');
    $live = ($this->open)('/feed');
    $request = Request::create('http://localhost/beacon', 'POST', cookies: [Lens::BROWSER_COOKIE => $this->browser, 'laradumps_lens_gone' => $old], server: ['HTTP_SEC_FETCH_MODE' => 'no-cors', 'HTTP_REFERER' => 'http://localhost/feed']);
    $middleware = new LensMiddleware();
    $middleware->terminate($request, $middleware->handle($request, function (Request $request) {
        $request->cookies->set('laradumps_lens_gone', null);

        return new JsonResponse([]);
    }));
    app()->terminate();

    expect(($this->paths)($old))->toBe(['/feed'])
        ->and(($this->paths)($live))->toBe(['/feed', '/beacon']);
});

it('drops a request without a page header when its referer does not name a single tab', function () {
    $tabA = ($this->open)('/feed');
    $tabB = ($this->open)('/feed');

    ($this->visit)('/beacon', ['HTTP_SEC_FETCH_MODE' => 'no-cors', 'HTTP_REFERER' => 'http://localhost/feed'], fn () => new JsonResponse([]));
    ($this->visit)('/beacon', ['HTTP_SEC_FETCH_MODE' => 'no-cors'], fn () => new JsonResponse([]));

    expect(($this->paths)($tabA))->toBe(['/feed'])
        ->and(($this->paths)($tabB))->toBe(['/feed'])
        ->and(LensStore::backend())->toBe([]);
});

it('gives a redirect to the tab it left from, never to another tab of the browser', function () {
    $tabA = ($this->open)('/orders');
    $tabB = ($this->open)('/profile');

    ($this->visit)('/orders/1', ['HTTP_SEC_FETCH_MODE' => 'navigate', 'HTTP_REFERER' => 'http://localhost/orders'], fn () => new RedirectResponse('/orders/1/edit'));
    $landed = ($this->open)('/orders/1/edit');

    expect(($this->read)($tabB))->toBe(['/profile'])
        ->and(($this->read)($landed, '/profile'))->toBe(['/orders/1/edit'])
        ->and(($this->read)($tabA))->toBe(['/orders']);
});

it('lands a redirect on the page that read first after it when the tab it left is unknown', function () {
    ($this->visit)('/login', ['HTTP_SEC_FETCH_MODE' => 'navigate'], fn () => new RedirectResponse('/home'));
    $landed = ($this->open)('/home');

    expect(($this->read)($landed))->toBe(['/login', '/home'])
        ->and(($this->read)($landed))->toBe(['/login', '/home']);
});

it('does not open a Lens page for an HTML answer to a beacon', function () {
    $tab = ($this->open)('/feed');
    $expired = fn () => new Response('<html><body>Page Expired</body></html>', 419, ['Content-Type' => 'text/html']);

    $response = ($this->visit)('/page/time-spent/sig', ['HTTP_SEC_FETCH_MODE' => 'cors', 'HTTP_REFERER' => 'http://localhost/feed'], $expired);

    expect($response->getContent())->not->toContain('data-lens-page')
        ->and(($this->paths)($tab))->toBe(['/feed', '/page/time-spent/sig']);
});

it('does not take a 304 for a redirect', function () {
    $middleware = new LensMiddleware();
    $request = Request::create('http://localhost/wireui/assets/scripts', 'GET');

    expect($middleware->kindOf($request, new Response('', 304)))->not->toBe('redirect')
        ->and($middleware->kindOf($request, new RedirectResponse('http://localhost/next')))->toBe('redirect');
});
