<?php

use Illuminate\Http\Request;
use LaraDumps\LaraDumps\Lens\Lens;
use LaraDumps\LaraDumps\Observers\QueryCallSite;
use LaraDumps\LaraDumpsCore\Actions\Config;

beforeEach(function () {
    Lens::begin('req_123');
});

afterEach(function () {
    Lens::end();
    Lens::resetEnabledCache();
});

it('caps recorded payloads at MAX_PAYLOADS and increments dropped count', function () {
    for ($i = 0; $i < Lens::MAX_PAYLOADS + 5; $i++) {
        Lens::record(['id' => (string) $i, 'type' => 'dump', 'body' => "test $i"]);
    }

    $summary = Lens::summary();
    expect($summary['dropped'])->toBe(5)
        ->and($summary['dumps'])->toBe(Lens::MAX_PAYLOADS);

    $end = Lens::end();
    expect($end['dropped'])->toBe(5)
        ->and($end['payloads'])->toHaveCount(Lens::MAX_PAYLOADS);
});

it('reads the per-tab cap from lens.max_entries, clamped to the hard cap', function () {
    Config::sendInTests(true);
    Config::set('lens.max_entries', 80);

    try {
        Lens::begin('req_limit');
        for ($i = 0; $i < 85; $i++) {
            Lens::record(['id' => (string) $i, 'type' => 'dump', 'body' => "test $i"]);
        }

        $summary = Lens::summary();
        expect($summary['dumps'])->toBe(80)
            ->and($summary['dropped'])->toBe(5)
            ->and($summary['limit'])->toBe(80);

        Config::set('lens.max_entries', 999999);
        Lens::begin('req_cap');
        expect(Lens::maxEntries())->toBe(Lens::MAX_PAYLOADS_CAP);

        Config::set('lens.max_entries', 'lots');
        Lens::begin('req_bad');
        expect(Lens::maxEntries())->toBe(Lens::MAX_PAYLOADS);
    } finally {
        Config::set('lens.max_entries', 50);
        Config::sendInTests(false);
    }
});

it('does not record outside a begin/end pair', function () {
    Lens::end();

    Lens::record(['id' => '1', 'type' => 'dump']);
    $summary = Lens::summary();

    expect($summary['dumps'])->toBe(0)
        ->and($summary['dropped'])->toBe(0);
});

it('calculates summary counts for dumps, queries, duplicates, failed queries, and off observers', function () {
    Lens::record(['id' => '1', 'type' => 'dump', 'body' => 'd1']);
    Lens::record(['id' => '2', 'type' => 'dump', 'body' => 'd2']);
    Lens::record(['id' => '3', 'type' => 'patch', 'body' => ['ref' => '1', 'set' => ['label' => 'meta']]]);

    Lens::record(['id' => '5', 'type' => 'queries', 'body' => ['query' => ['sql' => 'SELECT 1']]]);
    Lens::record(['id' => '6', 'type' => 'queries', 'body' => ['query' => ['sql' => 'SELECT 1']]]);
    Lens::record(['id' => '7', 'type' => 'queries', 'body' => ['query' => ['sql' => 'SELECT 2'], 'failed' => true]]);
    Lens::record(['id' => '8', 'type' => 'queries', 'body' => ['query' => ['sql' => 'commit'], 'transaction' => 'commit']]);

    $summary = Lens::summary();

    expect($summary['dumps'])->toBe(2)
        ->and($summary['queries'])->toBe(3)
        ->and($summary['duplicates'])->toBe(2)
        ->and($summary['failed'])->toBe(1)
        ->and($summary['n_plus_one'])->toBe(0)
        ->and($summary['dropped'])->toBe(0)
        ->and($summary['off'])->toBeArray();
});

it('verifies allowedRequest accepts local hosts and rejects forwarded headers or remote hosts', function () {
    $makeRequest = function (string $host, array $headers = []): Request {
        $request = Request::create("http://{$host}/");
        $request->headers->add($headers);

        return $request;
    };

    expect(Lens::allowedRequest($makeRequest('localhost')))->toBeTrue()
        ->and(Lens::allowedRequest($makeRequest('127.0.0.1')))->toBeTrue()
        ->and(Lens::allowedRequest($makeRequest('[::1]')))->toBeTrue()
        ->and(Lens::allowedRequest($makeRequest('myapp.test')))->toBeTrue()
        ->and(Lens::allowedRequest($makeRequest('myapp.localhost')))->toBeTrue();

    // Remote host
    expect(Lens::allowedRequest($makeRequest('example.com')))->toBeFalse();

    // Forwarded headers reject even local host
    expect(Lens::allowedRequest($makeRequest('localhost', ['X-Forwarded-For' => '1.2.3.4'])))->toBeFalse()
        ->and(Lens::allowedRequest($makeRequest('localhost', ['X-Forwarded-Host' => 'tunnel.ngrok.io'])))->toBeFalse()
        ->and(Lens::allowedRequest($makeRequest('localhost', ['Forwarded' => 'for=1.2.3.4'])))->toBeFalse();
});

it('counts an N+1 when one call site runs the same query shape with different bindings', function () {
    $query = fn (string $id, int $userId, int $line) => [
        'id' => $id,
        'type' => 'queries',
        'src' => ['file' => '/app/Post.php', 'line' => $line],
        'body' => ['query' => ['sql' => "select * from users where id = {$userId}", 'pattern' => 'select * from users where id = ?']],
    ];

    Lens::record($query('1', 1, 10));
    Lens::record($query('2', 2, 10));
    Lens::record($query('3', 3, 20));

    expect(Lens::summary())->toMatchArray(['n_plus_one' => 1, 'duplicates' => 0]);
});

it('counts an N+1 only when the same call stack repeats the query, not when callers share a helper line', function () {
    $query = fn (string $id, string $from, string $site) => [
        'id' => $id,
        'type' => 'queries',
        'src' => ['file' => '/app/MeasureTrackedTime.php', 'line' => 78],
        'body' => ['query' => [
            'sql' => "select user_id from time_entries where user_id in (1, 2) and started_at >= '{$from}'",
            'pattern' => 'select user_id from time_entries where user_id in (?, ?) and started_at >= ?',
            'site' => $site,
        ]],
    ];

    Lens::record($query('1', '2026-12-01', 'kpis-current'));
    Lens::record($query('2', '2026-11-01', 'kpis-previous'));
    Lens::record($query('3', '2026-12-10', 'utilization'));

    expect(Lens::summary()['n_plus_one'])->toBe(0);

    Lens::record($query('4', '2026-12-02', 'loop'));
    Lens::record($query('5', '2026-12-03', 'loop'));

    expect(Lens::summary()['n_plus_one'])->toBe(1);
});

it('gives every pass of a loop the same call site and each caller its own', function () {
    $sites = [];
    $capture = function () use (&$sites): void {
        $sites[] = QueryCallSite::of(debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 50));
    };

    foreach ([1, 2, 3] as $ignored) {
        $capture();
    }
    $capture();
    $capture();

    expect($sites[0])->not->toBe('')
        ->and($sites[1])->toBe($sites[0])
        ->and($sites[2])->toBe($sites[0])
        ->and($sites[3])->not->toBe($sites[0])
        ->and($sites[4])->not->toBe($sites[3]);
});

it('counts queries past the cap with their time, without keeping them', function () {
    Lens::begin('req_overflow');
    for ($i = 0; $i < Lens::MAX_PAYLOADS; $i++) {
        Lens::record(['id' => "f$i", 'type' => 'queries', 'body' => ['query' => ['sql' => 'select 0', 'time' => 0.0]]]);
    }
    Lens::record(['id' => 'q1', 'type' => 'queries', 'body' => ['query' => ['sql' => 'select 1', 'time' => 2.5]]]);
    Lens::overflow('queries', 1.5);
    Lens::record(['id' => 't1', 'type' => 'queries', 'body' => ['transaction' => 'begin', 'query' => ['sql' => 'begin']]]);

    $summary = Lens::summary();
    expect($summary['overflow'])->toBe(['queries' => 2])
        ->and($summary['overflow_query_ms'])->toBe(4.0)
        ->and($summary['dropped'])->toBe(2)
        ->and($summary['counts'])->toBe(['queries' => Lens::MAX_PAYLOADS]);

    $end = Lens::end();
    expect($end['summary']['overflow'])->toBe(['queries' => 2])
        ->and($end['payloads'])->toHaveCount(Lens::MAX_PAYLOADS);
});

it('splits the request into phases from the marks Laravel announces', function () {
    Lens::begin('req_phases');
    Lens::mark('routed');
    Lens::mark('preparing');
    Lens::mark('prepared');
    Lens::mark('handled');
    Lens::mark('routed');

    $labels = array_column(Lens::end()['timeline'], 'label');

    expect(array_slice($labels, -5))->toBe(['Routing', 'Middleware and controller', 'Response', 'After middleware', 'Sending and terminating']);
});

it('caps each tab on its own so queries never starve dumps and logs', function () {
    for ($i = 0; $i < 120; $i++) {
        Lens::record(['id' => "q$i", 'type' => 'queries', 'body' => ['query' => ['sql' => 'select 1', 'time' => 1.0]]]);
    }
    Lens::record(['id' => 'd1', 'type' => 'dump', 'body' => 'x']);
    Lens::record(['id' => 'l1', 'type' => 'log_application', 'body' => ['message' => 'w']]);

    $end = Lens::end();
    $ids = array_column($end['payloads'], 'id');

    expect($end['payloads'])->toHaveCount(Lens::MAX_PAYLOADS + 2)
        ->and($ids)->toContain('d1', 'l1')
        ->and($end['dropped'])->toBe(120 - Lens::MAX_PAYLOADS);
});

it('does not count lens screens as dumps', function () {
    expect(Lens::tabOf('lens_screen'))->toBeNull();
});

it('splits Bootstrap and Global middleware at booted and skips LARAVEL_START under Octane', function () {
    $beginHr = hrtime(true);
    $startedAt = microtime(true);
    Lens::setAppStart($startedAt - 0.04);
    Lens::markBooted($beginHr - 8_000_000);
    Lens::markOctane(false);

    try {
        Lens::begin('req_boot_split', $startedAt, $beginHr);
        Lens::mark('routed');
        $record = Lens::end();
        $timeline = $record['timeline'];
        $labels = array_column($timeline, 'label');

        expect(array_slice($labels, 0, 3))->toBe(['Bootstrap', 'Global middleware', 'Routing']);
        expect($timeline[0]['ms'])->toBeGreaterThanOrEqual(31.0)->toBeLessThan(33.0);
        expect($timeline[1]['ms'])->toBeGreaterThanOrEqual(7.9)->toBeLessThan(8.1);
        expect($record['duration_ms'])->toEqualWithDelta(array_sum(array_column($timeline, 'ms')), 0.05);

        expect(Lens::serverMsSince($startedAt, $beginHr, $beginHr + 10_000_000))->toBe(50.0);

        Lens::markOctane(true);
        expect(Lens::serverMsSince($startedAt, $beginHr, $beginHr + 10_000_000))->toBe(10.0);

        Lens::begin('req_octane', $startedAt, $beginHr);
        $octaneLabels = array_column(Lens::end()['timeline'], 'label');
        expect($octaneLabels[0])->toBe('Routing');
    } finally {
        Lens::markOctane(false);
        Lens::markBooted(0);
        Lens::setAppStart(null);
    }
});

it('reports milliseconds since the timeline origin only while a request is recording', function () {
    $first = Lens::sinceOriginMs();
    usleep(2000);
    $second = Lens::sinceOriginMs();

    expect($first)->toBeFloat()
        ->and($second)->toBeGreaterThan($first);

    Lens::end();

    expect(Lens::sinceOriginMs())->toBeNull();
});

it('stamps every recorded payload, queries included, with its offset from the timeline origin', function () {
    Lens::record(['id' => 'a', 'type' => 'dump', 'body' => 'x']);
    Lens::record(['id' => 'b', 'type' => 'queries', 'body' => []]);

    $payloads = Lens::end()['payloads'];

    expect($payloads[0]['t'])->toBeFloat()
        ->and($payloads[1]['t'])->toBeFloat()
        ->and($payloads[1]['t'])->toBeGreaterThanOrEqual($payloads[0]['t']);
});

it('ignores a local Host header on a site whose own URL is public', function (string $spoofed) {
    $request = Request::create('http://'.$spoofed.'/checkout', 'GET', server: ['REMOTE_ADDR' => '127.0.0.1']);

    config(['app.url' => 'https://shop.example.com']);
    expect(Lens::allowedRequest($request))->toBeFalse();

    config(['app.url' => null]);
    expect(Lens::allowedRequest($request))->toBeFalse();

    config(['app.url' => 'http://shop.test']);
    expect(Lens::allowedRequest($request))->toBeTrue();
})->with(['localhost', '127.0.0.1', 'anything.test', 'anything.localhost']);

it('refuses a client outside the local networks that sends a local Host header', function (?string $address, bool $allowed) {
    config(['app.url' => 'http://shop.test']);
    $request = Request::create('http://localhost/checkout');
    $request->server->set('REMOTE_ADDR', $address);

    expect(Lens::allowedRequest($request))->toBe($allowed);
})->with([
    'this machine' => ['127.0.0.1', true],
    'this machine over IPv6' => ['::1', true],
    'IPv4 inside IPv6' => ['::ffff:127.0.0.1', true],
    'Docker' => ['172.18.0.1', true],
    'Docker Desktop' => ['192.168.65.1', true],
    'OrbStack' => ['198.19.249.3', true],
    'unix socket' => ['unix:', true],
    'internet' => ['8.8.8.8', false],
    'internet over IPv6' => ['2606:4700::1111', false],
    'internet, IPv4 inside IPv6' => ['::ffff:8.8.8.8', false],
    'no address' => [null, false],
]);

it('lets a host listed in lens.hosts in from any address', function () {
    withLensYaml("    queries: true\n  hosts: [staging.example.com]", function () {
        $request = Request::create('https://staging.example.com/', server: ['REMOTE_ADDR' => '8.8.8.8']);

        expect(Lens::allowedRequest($request))->toBeTrue();
    });
});
