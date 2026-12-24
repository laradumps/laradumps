<?php

use Illuminate\Support\Facades\Config as LaravelConfig;
use LaraDumps\LaraDumps\LaraDumpsServiceProvider;
use LaraDumps\LaraDumps\Lens\{Lens, LensHistory, LensStore};
use LaraDumps\LaraDumps\Lens\LensPlugins;
use LaraDumps\LaraDumpsCore\Actions\Config;

beforeEach(function () {
    LaravelConfig::set('app.key', 'base64:J25zZWRlc2VjdXJlMTIzNDU2Nzg5MDEyMzQ1Njc4OTA=');
    $this->withCredentials()->withUnencryptedCookie(Lens::BROWSER_COOKIE, LENS_BROWSER);
    $this->tempDir = sys_get_temp_dir().'/laradumps_lens_ctrl_'.bin2hex(random_bytes(6));
    @mkdir($this->tempDir, 0700, true);
    LensStore::setStorageDir($this->tempDir);

    (new LaraDumpsServiceProvider(app()))->registerLensRoutes();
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
});

it('serves app.js gzipped to browsers that accept it', function () {
    $plain = file_get_contents(__DIR__.'/../../../resources/lens/app.js');

    $brotli = $this->get('/_laradumps/lens/app.js', ['Accept-Encoding' => 'gzip, br'])
        ->assertStatus(200)
        ->assertHeader('Content-Encoding', 'br');
    expect($brotli->getContent())->toBe(file_get_contents(__DIR__.'/../../../resources/lens/app.js.br'));

    $gzipped = $this->get('/_laradumps/lens/app.js', ['Accept-Encoding' => 'gzip'])
        ->assertStatus(200)
        ->assertHeader('Content-Encoding', 'gzip');
    expect(gzdecode($gzipped->getContent()))->toBe($plain);

    $raw = $this->get('/_laradumps/lens/app.js', ['Accept-Encoding' => 'identity']);
    expect($raw->headers->has('Content-Encoding'))->toBeFalse()
        ->and($raw->getContent())->toBe($plain);
});

it('returns 404 for invalid page id length or characters', function () {
    $this->get('/_laradumps/lens/pages/invalid-page-id?token=test')
        ->assertStatus(404);
});

it('returns 404 for wrong or missing HMAC token', function () {
    $page = bin2hex(random_bytes(16));
    LensStore::append($page, [
        'id' => 'rec_1',
        'kind' => 'page',
        'method' => 'GET',
        'path' => '/',
        'route' => null,
        'status' => 200,
        'duration_ms' => 1.0,
        'started_at' => microtime(true),
        'payloads' => [],
        'dropped' => 0,
    ]);

    // Missing token
    $this->get("/_laradumps/lens/pages/$page")
        ->assertStatus(404);

    // Wrong token
    $this->get("/_laradumps/lens/pages/$page?token=wrong_token")
        ->assertStatus(404);
});

it('refuses every page action without the token of this browser', function (string $method, string $action) {
    $page = bin2hex(random_bytes(16));
    LensStore::append($page, ['id' => 'rec', 'method' => 'GET', 'route_uri' => 'orders', 'payloads' => [], 'summary' => []]);

    $this->json($method, "/_laradumps/lens/pages/{$page}{$action}")->assertNotFound();
    $this->json($method, "/_laradumps/lens/pages/{$page}{$action}?token=".str_repeat('a', 64))->assertNotFound();
})->with([
    ['GET', ''], ['GET', '/records'], ['GET', '/history'], ['DELETE', '/history'], ['GET', '/explain/rec/p'], ['GET', '/flags'],
    ['GET', '/baselines'], ['POST', '/baselines'], ['PATCH', '/baselines'], ['DELETE', '/baselines'], ['GET', '/compare/rec'],
    ['POST', '/sync-config'], ['POST', '/observers'], ['POST', '/store'], ['POST', '/livewire-state'],
    ['GET', '/updates'], ['POST', '/updates'], ['GET', '/updates/status'],
]);

it('returns page data JSON with no-store and nosniff headers for valid token', function () {
    $page = bin2hex(random_bytes(16));
    $token = Lens::token($page, LENS_BROWSER);

    LensStore::append($page, [
        'id' => 'rec_1',
        'kind' => 'page',
        'method' => 'GET',
        'path' => '/dashboard',
        'route' => 'dashboard',
        'status' => 200,
        'duration_ms' => 2.5,
        'started_at' => microtime(true),
        'payloads' => [
            ['id' => 'p1', 'type' => 'dump', 'content' => 'hello'],
        ],
        'dropped' => 0,
    ]);

    $response = $this->get("/_laradumps/lens/pages/$page?token=$token")
        ->assertStatus(200)
        ->assertHeader('Content-Type', 'application/json; charset=utf-8')
        ->assertHeader('X-Content-Type-Options', 'nosniff');

    expect($response->headers->get('Cache-Control'))->toContain('no-store');

    $json = $response->json();
    expect($json['page'])->toBe($page)
        ->and($json['requests'])->toHaveCount(1)
        ->and($json['cursor'])->toBe((string) filesize(LensStore::filePath($page)))
        ->and($json['truncated'])->toBeFalse();
});

it('returns backend records after a cursor, light without payloads, and loads them by id', function () {
    $page = bin2hex(random_bytes(16));
    $token = Lens::token($page, LENS_BROWSER);
    LensStore::append($page, ['id' => 'rec_1', 'kind' => 'page', 'payloads' => []]);
    LensStore::appendBackend(['id' => 'cmd_1', 'kind' => 'command', 'payloads' => [['id' => 'p1', 'type' => 'dump']]]);
    LensStore::appendBackend(['id' => 'job_1', 'kind' => 'job', 'payloads' => []]);

    $first = $this->get("/_laradumps/lens/pages/$page?token=$token&light=1&backend=")->assertStatus(200)->json();
    $next = $this->get("/_laradumps/lens/pages/$page?token=$token&backend=cmd_1")->json();
    $plain = $this->get("/_laradumps/lens/pages/$page?token=$token")->json();
    $loaded = $this->get("/_laradumps/lens/pages/$page/records?token=$token&ids=cmd_1")->json();

    expect(array_column($first['backend'], 'id'))->toBe(['cmd_1', 'job_1'])
        ->and($first['backend'][0])->not->toHaveKey('payloads')
        ->and(array_column($next['backend'], 'id'))->toBe(['job_1'])
        ->and($plain)->not->toHaveKey('backend')
        ->and($loaded['requests'][0]['payloads'][0]['id'])->toBe('p1');
});

it('tells the first page read whether lens.observers.livewire is on, so the panel can hide the tab', function () {
    LensPlugins::detectUsing(fn () => true);
    $page = bin2hex(random_bytes(16));
    $token = Lens::token($page, LENS_BROWSER);
    LensStore::append($page, ['id' => '0123456789abcdef', 'payloads' => []]);

    [$on, $off, $later] = [
        withLensYaml('    livewire: true', fn () => $this->get("/_laradumps/lens/pages/$page?token=$token&light=1")->json()),
        withLensYaml('    livewire: false', fn () => $this->get("/_laradumps/lens/pages/$page?token=$token&light=1")->json()),
        withLensYaml('    livewire: true', fn () => $this->get("/_laradumps/lens/pages/$page?token=$token&since=0")->json()),
    ];

    expect($on['livewire'])->toBeTrue()
        ->and($off['livewire'])->toBeFalse()
        ->and($later)->not->toHaveKey('livewire')
        ->and($later)->not->toHaveKey('plugins')
        ->and(array_column($on['plugins'], 'id'))->toContain('brain', 'livewire')
        ->and($on['slow_query_ms'])->toBe(100)
        ->and($later['slow_query_ms'])->toBe(100);
});

function lensQueryRecord(string $id, string $payloadId, string $sql, int $padding = 0): array
{
    return [
        'id' => $id,
        'kind' => 'ajax',
        'method' => 'GET',
        'path' => '/',
        'route' => null,
        'status' => 200,
        'duration_ms' => 1.0,
        'started_at' => microtime(true),
        'payloads' => [
            ['id' => $payloadId, 'type' => 'queries', 'body' => ['connectionName' => null, 'query' => ['sql' => $sql, 'time' => 1.0]]],
            ...($padding ? [['id' => 'pad', 'type' => 'dump', 'body' => str_repeat('x', $padding)]] : []),
        ],
        'dropped' => 0,
    ];
}

it('lists requests without entries when light, and returns them by id', function () {
    $page = bin2hex(random_bytes(16));
    $token = Lens::token($page, LENS_BROWSER);
    LensStore::append($page, lensQueryRecord('rec_a', 'q1', 'select 1'));
    LensStore::append($page, lensQueryRecord('rec_b', 'q2', 'select 2'));

    $light = $this->get("/_laradumps/lens/pages/$page?token=$token&light=1")->assertOk()->json();
    expect(array_column($light['requests'], 'id'))->toBe(['rec_a', 'rec_b'])
        ->and(array_key_exists('payloads', $light['requests'][0]))->toBeFalse();

    $full = $this->get("/_laradumps/lens/pages/$page/records?token=$token&ids=rec_b")->assertOk()->json();
    expect(array_column($full['requests'], 'id'))->toBe(['rec_b'])
        ->and($full['requests'][0]['payloads'][0]['id'])->toBe('q2');

    $this->get("/_laradumps/lens/pages/$page/records?token=wrong&ids=rec_b")->assertNotFound();
});

it('runs EXPLAIN only for a stored single SELECT', function () {
    $page = bin2hex(random_bytes(16));
    $token = Lens::token($page, LENS_BROWSER);
    LensStore::append($page, lensQueryRecord('rec_a', 'q1', 'select 1'));
    LensStore::append($page, lensQueryRecord('rec_b', 'q2', 'delete from users'));
    LensStore::append($page, lensQueryRecord('rec_c', 'q3', 'select 1; delete from users'));

    $rows = $this->get("/_laradumps/lens/pages/$page/explain/rec_a/q1?token=$token")->assertOk()->json('rows');
    expect($rows)->toBeArray()->not->toBeEmpty();

    $this->get("/_laradumps/lens/pages/$page/explain/rec_b/q2?token=$token")->assertStatus(422);
    $this->get("/_laradumps/lens/pages/$page/explain/rec_c/q3?token=$token")->assertStatus(422);
    $this->get("/_laradumps/lens/pages/$page/explain/rec_a/missing?token=$token")->assertNotFound();
    $this->get("/_laradumps/lens/pages/$page/explain/rec_a/q1?token=wrong")->assertNotFound();
});

it('gzips page data over 64 KB for browsers that accept it', function () {
    $page = bin2hex(random_bytes(16));
    $token = Lens::token($page, LENS_BROWSER);
    LensStore::append($page, lensQueryRecord('rec_a', 'q1', 'select 1', 100 * 1024));

    $response = $this->get("/_laradumps/lens/pages/$page?token=$token", ['Accept-Encoding' => 'gzip'])
        ->assertOk()
        ->assertHeader('Content-Encoding', 'gzip');

    expect(json_decode(gzdecode($response->getContent()), true)['requests'][0]['id'])->toBe('rec_a');
});

it('serves the tab page that mounts the Lens app on its own', function () {
    $this->get('/_laradumps/lens/tab')
        ->assertStatus(200)
        ->assertHeader('Content-Type', 'text/html; charset=utf-8')
        ->assertSee('<laradumps-lens data-lens-tab data-page="', false)
        ->assertSee('<script src="app.js?v=', false)
        ->assertSee('<link rel="manifest" href="manifest.webmanifest">', false);
});

it('opens the tab on a page of its own that lists requests made without a page', function () {
    LensStore::appendBackend(['id' => 'api_1', 'kind' => 'api', 'method' => 'GET', 'path' => '/api/orders', 'route' => null, 'status' => 200, 'duration_ms' => 1, 'started_at' => 1, 'payloads' => [], 'dropped' => 0]);

    $tab = $this->get('/_laradumps/lens/tab')->assertOk();
    preg_match('/data-page="([a-f0-9]{32})" data-token="([a-f0-9]{64})"/', $tab->getContent(), $boot);
    $browser = collect($tab->headers->getCookies())->first(fn ($cookie) => $cookie->getName() === Lens::BROWSER_COOKIE);

    expect($boot)->toHaveCount(3)->and($browser?->getValue())->toBe(LENS_BROWSER);

    $this->get("/_laradumps/lens/pages/{$boot[1]}?token={$boot[2]}&backend=")
        ->assertOk()
        ->assertJsonPath('requests', [])
        ->assertJsonPath('backend.0.id', 'api_1');

    $this->withUnencryptedCookie(Lens::BROWSER_COOKIE, str_repeat('b', 32))
        ->get("/_laradumps/lens/pages/{$boot[1]}?token={$boot[2]}")
        ->assertNotFound();
});

it('clears the history only for a page of this browser', fn () => withLensYaml('    history: true', function () {
    LensHistory::append(['id' => 'h1', 'kind' => 'api', 'method' => 'GET', 'path' => '/api/orders', 'route' => null, 'status' => 200, 'duration_ms' => 1, 'started_at' => time(), 'payloads' => [], 'dropped' => 0]);
    $page = bin2hex(random_bytes(16));
    LensStore::open($page);
    $token = Lens::token($page, LENS_BROWSER);

    $this->withUnencryptedCookie(Lens::BROWSER_COOKIE, str_repeat('d', 32))
        ->delete("/_laradumps/lens/pages/$page/history?token=$token")
        ->assertNotFound();
    expect(LensHistory::search([]))->toHaveCount(1);

    $this->withUnencryptedCookie(Lens::BROWSER_COOKIE, LENS_BROWSER)
        ->delete("/_laradumps/lens/pages/$page/history?token=$token")
        ->assertOk()
        ->assertJsonPath('requests', []);
    expect(LensHistory::search([]))->toBe([]);
}));

it('serves what the browser needs to install the tab as an app', function () {
    $manifest = $this->get('/_laradumps/lens/manifest.webmanifest')
        ->assertStatus(200)
        ->assertHeader('Content-Type', 'application/manifest+json')
        ->json();

    expect($manifest)->toMatchArray(['start_url' => 'tab', 'scope' => './', 'display' => 'standalone'])
        ->and(array_column($manifest['icons'], 'sizes'))->toBe(['192x192', '512x512']);

    $this->get('/_laradumps/lens/sw.js')->assertStatus(200)->assertHeader('Content-Type', 'application/javascript; charset=utf-8');
    $this->get('/_laradumps/lens/icon-512.png')->assertStatus(200)->assertHeader('Content-Type', 'image/png');
    $this->get('/_laradumps/lens/icon-64.png')->assertStatus(404);
});

it('hides every Lens route from hosts that are not local or listed', function (string $path) {
    $this->get('http://app.example.com'.$path)->assertStatus(404);
    $this->get($path, ['X-Forwarded-For' => '203.0.113.9'])->assertStatus(404);
})->with([
    '/_laradumps/lens/tab',
    '/_laradumps/lens/loader.js',
    '/_laradumps/lens/livewire.js',
    '/_laradumps/lens/app.js',
    '/_laradumps/lens/manifest.webmanifest',
    '/_laradumps/lens/sw.js',
    '/_laradumps/lens/pages/'.str_repeat('a', 32).'?token=x',
]);

it('hides Lens from a spoofed localhost Host on a site whose APP_URL is public', function () {
    config(['app.url' => 'https://shop.example.com']);

    $this->get('http://localhost/_laradumps/lens/tab')->assertStatus(404);
    $this->get('http://shop.test/_laradumps/lens/app.js')->assertStatus(404);
});

it('asks crawlers not to index Lens routes', function () {
    $response = $this->get('/_laradumps/lens/tab')
        ->assertStatus(200)
        ->assertHeader('X-Robots-Tag', 'noindex, nofollow');

    expect($response->getContent())->toContain('data:image/svg+xml');
});

it('refuses a page link opened in another browser', function () {
    $page = bin2hex(random_bytes(16));
    LensStore::append($page, ['id' => 'rec_1', 'kind' => 'page', 'method' => 'GET', 'path' => '/', 'route' => null, 'status' => 200, 'duration_ms' => 1, 'started_at' => 1, 'payloads' => [], 'dropped' => 0]);
    $token = Lens::token($page, LENS_BROWSER);

    $this->get("/_laradumps/lens/pages/{$page}?token={$token}")->assertStatus(200);

    $this->withUnencryptedCookie(Lens::BROWSER_COOKIE, str_repeat('b', 32))
        ->get("/_laradumps/lens/pages/{$page}?token={$token}")
        ->assertStatus(404);

    $this->unencryptedCookies = [];
    $this->get("/_laradumps/lens/pages/{$page}?token={$token}")->assertStatus(404);
});

it('serves the Livewire plugin as an immutable script', function () {
    $this->get('/_laradumps/lens/livewire.js')
        ->assertStatus(200)
        ->assertHeader('Content-Type', 'application/javascript; charset=utf-8')
        ->assertHeader('Cache-Control', 'immutable, max-age=31536000, public');
});

it('reports config_diff on first page read and syncs laradumps.yaml on POST sync-config', function () {
    $page = bin2hex(random_bytes(16));
    LensStore::append($page, ['id' => 'rec_1', 'kind' => 'page', 'method' => 'GET', 'path' => '/', 'route' => null, 'status' => 200, 'duration_ms' => 1, 'started_at' => 1, 'payloads' => [], 'dropped' => 0]);
    $token = Lens::token($page, LENS_BROWSER);

    $this->get("/_laradumps/lens/pages/{$page}?token={$token}")
        ->assertStatus(200)
        ->assertJsonStructure(['config_diff' => ['missing', 'removed', 'legacy']]);

    $this->post("/_laradumps/lens/pages/{$page}/sync-config?token={$token}")
        ->assertStatus(200)
        ->assertJsonPath('ok', true)
        ->assertJsonStructure(['config_diff' => ['missing', 'removed', 'legacy']]);
});

it('returns lens observer states and updates laradumps.yaml on POST observers', function () {
    LensPlugins::detectUsing(fn () => true);
    $dir = sys_get_temp_dir().'/ld_lens_ctrl_obs_'.bin2hex(random_bytes(4));
    mkdir($dir);
    $file = $dir.'/laradumps.yaml';
    file_put_contents($file, "version: 4\napp:\n  in_testing: true\nlens:\n  enabled: true\n  observers:\n    cache: false\n    livewire: false\n");

    $ref = new ReflectionClass(Config::class);
    $pathProp = $ref->getProperty('configFilePath');
    $cacheProp = $ref->getProperty('cachedContent');
    $origPath = $pathProp->isInitialized() ? $pathProp->getValue() : null;
    $origCache = $cacheProp->getValue();

    try {
        $pathProp->setValue(null, $file);
        $cacheProp->setValue(null, null);

        $page = bin2hex(random_bytes(16));
        LensStore::append($page, ['id' => 'rec_1', 'kind' => 'page', 'method' => 'GET', 'path' => '/', 'route' => null, 'status' => 200, 'duration_ms' => 1, 'started_at' => 1, 'payloads' => [], 'dropped' => 0]);
        $token = Lens::token($page, LENS_BROWSER);

        $this->get("/_laradumps/lens/pages/{$page}?token={$token}")
            ->assertOk()
            ->assertJsonPath('observers.cache', false)
            ->assertJsonPath('observers.livewire', false);

        $this->postJson("/_laradumps/lens/pages/{$page}/observers?token={$token}", ['observer' => 'cache', 'enabled' => true])
            ->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('observers.cache', true)
            ->assertJsonPath('livewire', false);

        $this->postJson("/_laradumps/lens/pages/{$page}/observers?token={$token}", ['observer' => 'livewire', 'enabled' => true])
            ->assertOk()
            ->assertJsonPath('observers.livewire', true)
            ->assertJsonPath('livewire', true);

        expect(file_get_contents($file))->toContain('cache: true')->toContain('livewire: true');

        $this->postJson("/_laradumps/lens/pages/{$page}/observers?token={$token}", ['observer' => 'unknown', 'enabled' => true])
            ->assertStatus(422);

        $this->postJson("/_laradumps/lens/pages/{$page}/observers?token=wrong", ['observer' => 'cache', 'enabled' => false])
            ->assertNotFound();
    } finally {
        if ($origPath !== null) {
            $pathProp->setValue(null, $origPath);
        }
        $cacheProp->setValue(null, $origCache);
        @unlink($file);
        @rmdir($dir);
    }
});

it('reports store usage and saves a new store limit to laradumps.yaml', function () {
    $dir = sys_get_temp_dir().'/ld_lens_ctrl_store_'.bin2hex(random_bytes(4));
    mkdir($dir);
    $file = $dir.'/laradumps.yaml';
    file_put_contents($file, "version: 4\napp:\n  in_testing: true\nlens:\n  enabled: true\n");

    $ref = new ReflectionClass(Config::class);
    $pathProp = $ref->getProperty('configFilePath');
    $cacheProp = $ref->getProperty('cachedContent');
    $origPath = $pathProp->isInitialized() ? $pathProp->getValue() : null;
    $origCache = $cacheProp->getValue();

    try {
        $pathProp->setValue(null, $file);
        $cacheProp->setValue(null, null);

        $page = bin2hex(random_bytes(16));
        LensStore::append($page, ['id' => 'rec_1', 'kind' => 'page', 'method' => 'GET', 'path' => '/', 'route' => null, 'status' => 200, 'duration_ms' => 1, 'started_at' => 1, 'payloads' => [], 'dropped' => 0]);
        $token = Lens::token($page, LENS_BROWSER);

        $usage = $this->get("/_laradumps/lens/pages/{$page}?token={$token}")
            ->assertOk()
            ->assertJsonPath('store.limit_mb', 10)
            ->json('store.used_bytes');
        expect($usage)->toBeGreaterThan(0);

        $this->postJson("/_laradumps/lens/pages/{$page}/store?token={$token}", ['limit_mb' => 50])
            ->assertOk()
            ->assertJsonPath('store.limit_mb', 50);
        expect(file_get_contents($file))->toContain('store_mb: 50');

        $this->postJson("/_laradumps/lens/pages/{$page}/store?token={$token}", ['limit_mb' => 0])->assertStatus(422);
        $this->postJson("/_laradumps/lens/pages/{$page}/store?token={$token}", ['limit_mb' => 5000])->assertStatus(422);
        $this->postJson("/_laradumps/lens/pages/{$page}/store?token=wrong", ['limit_mb' => 20])->assertNotFound();
    } finally {
        if ($origPath !== null) {
            $pathProp->setValue(null, $origPath);
        }
        $cacheProp->setValue(null, $origCache);
        @unlink($file);
        @rmdir($dir);
    }
});
