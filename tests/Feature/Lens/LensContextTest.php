<?php

use Illuminate\Support\Facades\DB;
use LaraDumps\LaraDumps\Commands\LensContextCommand;
use LaraDumps\LaraDumps\Lens\{Lens, LensContext, LensInspector, LensScreens, LensStore, LensWatchRows};
use LaraDumps\LaraDumps\Observers\QueryObserver;
use LaraDumps\LaraDumpsCore\Actions\WireEncoder;
use LaraDumps\LaraDumpsCore\Dispatcher\Capture;

beforeEach(function () {
    $this->tempDir = sys_get_temp_dir().'/laradumps_lens_context_'.bin2hex(random_bytes(6));
    @mkdir($this->tempDir, 0700, true);
    LensStore::setStorageDir($this->tempDir);
});

afterEach(function () {
    foreach (glob($this->tempDir.'/*') ?: [] as $file) {
        @unlink($file);
    }
    @rmdir($this->tempDir);
    LensStore::setStorageDir(null);
});

function contextQuery(string $id, string $sql, string $pattern): array
{
    return ['id' => $id, 'type' => 'queries', 'src' => ['file' => '/app/OrderController.php', 'line' => 31], 'body' => ['connectionName' => null, 'query' => ['sql' => $sql, 'pattern' => $pattern, 'time' => 1.5], 'trace' => [['file' => '/app/OrderController.php', 'line' => 31], ['file' => '/app/Kernel.php', 'line' => 9]]]];
}

function contextDump(string $id, mixed $value, int $line = 12): array
{
    return ['id' => $id, 'type' => 'dump', 'src' => ['file' => 'app/Http/Controllers/OrderController.php', 'line' => $line], 'body' => ['dump' => WireEncoder::encode($value, true)[0], 'variable_type' => gettype($value), 'variable_name' => '$order']];
}

function contextRecord(string $id, array $payloads, array $extra = []): array
{
    return $extra + [
        'id' => $id,
        'kind' => 'page',
        'method' => 'GET',
        'path' => '/orders/42',
        'route_uri' => 'orders/{order}',
        'action' => LensContextCommand::class.'@read',
        'git' => ['branch' => 'main', 'commit' => str_repeat('a', 40)],
        'status' => 500,
        'duration_ms' => 212.4,
        'started_at' => microtime(true),
        'payloads' => $payloads,
        'dropped' => 0,
        'summary' => ['queries' => 3, 'query_ms' => 4.5, 'n_plus_one' => 1, 'dumps' => 1],
    ];
}

function contextFixture(): void
{
    LensStore::appendBackend(contextRecord('rec_old', [], ['started_at' => microtime(true) - 60, 'path' => '/old']));
    LensStore::appendBackend(contextRecord('rec_new', [
        contextQuery('q1', 'select * from items where order_id = 1', 'select * from items where order_id = ?'),
        contextQuery('q2', 'select * from items where order_id = 2', 'select * from items where order_id = ?'),
        contextQuery('q3', 'select * from orders where id = 42', 'select * from orders where id = ?'),
        contextDump('d1', ['id' => 42, 'total' => 9.5]),
        ['id' => 'e1', 'type' => 'log_application', 'body' => ['message' => 'Division by zero', 'level' => 'error', 'exception' => [
            'class' => 'DivisionByZeroError', 'file' => 'app/Services/Totals.php', 'line' => 18, 'trace' => ['App\Services\Totals->sum() app/Http/Controllers/OrderController.php:14'],
        ]]],
    ]));
}

it('prints the latest request as one Markdown report', function () {
    contextFixture();

    $report = LensContext::render(LensInspector::find('latest'));

    expect($report)
        ->toStartWith('# Lens context · GET /orders/42 · req rec_new · ')
        ->toContain('- Status: 500 · 212.4 ms · git main @ aaaaaaa')
        ->toMatch('/- Route: orders\/\{order\} → .+LensContextCommand@read \(.+LensContextCommand\.php:\d+\)/')
        ->toContain('- Summary: 3 queries (4.5 ms) · N+1 ×1 · 1 dumps')
        ->toContain("## Exception · DivisionByZeroError · item e1\nDivision by zero\nAt app/Services/Totals.php:18\n- App\\Services\\Totals->sum()")
        ->toContain("## Query ×2 · 3 ms · N+1 · item q1\n/app/OrderController.php:31\n```sql\nselect * from items where order_id = ?")
        ->toContain("## Dump \$order · item d1\nAt app/Http/Controllers/OrderController.php:12\n```\narray:2 {\n  id => 42\n  total => 9.5\n}")
        ->and(strpos($report, '## Exception'))->toBeLessThan(strpos($report, '## Query'))
        ->and(strpos($report, '## Query'))->toBeLessThan(strpos($report, '## Dump'));

    $this->artisan('lens:context')->expectsOutputToContain('req rec_new')->assertSuccessful();
    $this->artisan('lens:context', ['id' => 'rec_old'])->expectsOutputToContain('GET /old')->assertSuccessful();
});

it('puts the --item payload first, in full', function () {
    LensStore::appendBackend(contextRecord('rec_item', [
        contextDump('d1', 'first'),
        contextDump('d2', range(1, 60), 20),
        contextQuery('q1', 'select * from orders where id = 42', 'select * from orders where id = ?'),
    ]));

    $short = LensContext::render(LensInspector::find('rec_item'));
    expect($short)->toContain('… 22 more lines');

    $report = LensContext::render(LensInspector::find('rec_item'), 'd2');
    expect($report)
        ->not->toContain('more lines')
        ->toContain('  59 => 60')
        ->and(strpos($report, 'item d2'))->toBeLessThan(strpos($report, 'item d1'))
        ->and(substr_count($report, 'item d2'))->toBe(1);

    expect(LensContext::render(LensInspector::find('rec_item'), 'q1'))
        ->toContain("## Query · 1.5 ms · item q1\nAt /app/OrderController.php:31\n```sql\nselect * from orders where id = 42\n```\n- /app/OrderController.php:31\n- /app/Kernel.php:9");

    $this->artisan('lens:context', ['id' => 'rec_item', '--item' => 'd2'])->expectsOutputToContain('59 => 60')->assertSuccessful();
    $this->artisan('lens:context', ['id' => 'rec_item', '--item' => 'nope'])->expectsOutputToContain('No item nope in request rec_item.')->assertFailed();
});

it('fails with the lens:queries message for an unknown request', function () {
    contextFixture();

    $this->artisan('lens:context', ['id' => 'missing'])->expectsOutputToContain('No request missing.')->assertFailed();
    $this->artisan('lens:queries', ['id' => 'missing'])->expectsOutputToContain('No request missing.')->assertFailed();
    expect(LensInspector::notFound('missing'))->toContain('10 minutes');
});

it('redacts secrets in the path, dumps and exceptions', function () {
    LensStore::appendBackend(contextRecord('rec_secret', [
        contextDump('d1', ['email' => 'a@b.test', 'password' => 'hunter2', 'api_token' => 'tok_live_123']),
        ['id' => 'e1', 'type' => 'log_application', 'body' => ['message' => 'Bad login secret=sk_live_999', 'exception' => ['class' => 'RuntimeException', 'file' => 'a.php', 'line' => 1, 'trace' => []]]],
    ], ['path' => '/login?token=abc123&page=2']));

    $report = LensContext::render(LensInspector::find('rec_secret'), 'd1');

    expect($report)
        ->toContain('/login?token=[redacted]&page=2')
        ->toContain('email => "a@b.test"')
        ->toContain('password => "[redacted]"')
        ->not->toContain('hunter2')
        ->not->toContain('tok_live_123')
        ->not->toContain('abc123')
        ->not->toContain('sk_live_999');
});

it('caps the report size and ends with a run with --item line', function () {
    $dumps = array_map(fn (int $i): array => contextDump("d{$i}", str_repeat('x', 1000)), range(1, 30));
    LensStore::appendBackend(contextRecord('rec_big', $dumps));

    $report = LensContext::render(LensInspector::find('rec_big'), null, 5000);

    expect(strlen($report))->toBeLessThanOrEqual(5000 + 200)
        ->and($report)->toContain('item d1')
        ->not->toContain('item d30')
        ->toMatch('/\n(\d+) more, run with --item: d\d+, .*d30\n$/');

    preg_match('/(\d+) more, run/', $report, $match);
    expect((int) $match[1] + substr_count($report, '## Dump'))->toBe(30);

    expect(strlen(LensContext::render(LensInspector::find('rec_big'))))->toBeLessThanOrEqual(LensContext::MAX_CHARS + 500);
});

it('adds a section for each Lens screen an adapter built', function () {
    Lens::extend('env', function ($screen) {
        $screen->kv(['Tenant' => 'acme', 'api_key' => 'sk_live_1'], 'Context')
            ->table('Roles', ['Name', 'Guard'], array_map(fn (int $i): array => ["role{$i}", 'web'], range(1, 45)))
            ->timeline('Steps', [['label' => 'Boot', 'ms' => 1.5], ['label' => 'Resolve', 'tag' => 'cache']])
            ->dump('Config', ['driver' => 'redis', 'password' => 'hunter2']);
    });

    try {
        LensScreens::resetRequest();
        $screens = LensScreens::flush('rec_screen', []);
    } finally {
        Lens::resetAdapters();
        LensScreens::resetRequest();
    }

    LensStore::appendBackend(contextRecord('rec_screen', $screens));
    $id = $screens[0]['id'];
    $report = LensContext::render(LensInspector::find('rec_screen'));

    expect($report)
        ->toContain("## Screen Env · item {$id}\n### Context\n- Tenant: acme\n- api_key: [redacted]\n### Roles\n| Name | Guard |\n|---|---|\n| role1 | web |")
        ->toContain('… 7 more rows')
        ->toContain("### Steps\n- Boot · 1.5 ms\n- Resolve · cache")
        ->toContain("### Config\n```\narray:2 {\n  driver => \"redis\"\n  password => \"[redacted]\"\n}\n```")
        ->not->toContain('sk_live_1')
        ->not->toContain('hunter2');

    expect(LensContext::render(LensInspector::find('rec_screen'), $id))->toContain('| role45 | web |')->not->toContain('more rows');
});

it('prints a closure or unknown action without a source line', function (string $action) {
    LensStore::appendBackend(contextRecord('rec_closure', [], ['action' => $action]));

    expect(LensContext::render(LensInspector::find('rec_closure')))->toContain("- Route: orders/{order} → {$action}\n");
})->with(['Closure', 'App\\Missing\\Controller@index', 'Closure@__invoke']);

it('reads queries the observer recorded, with no build step at end, in lens:context, lens:queries, the inspector and the timeline', function () {
    app(QueryObserver::class)->disable();
    Capture::reset();
    Capture::addSink(fn (array $item) => Lens::record($item), 'lens');

    Lens::begin('rec_live');
    DB::select('select ? as v', [7]);
    DB::select('select ? as v', [8]);
    $pending = Lens::end();
    Capture::reset();

    LensStore::appendBackend(contextRecord('rec_live', $pending['payloads'], ['summary' => $pending['summary']]));
    [$first, $second] = $pending['payloads'];
    $record = LensInspector::find('rec_live');

    expect($record['payloads'][0]['t'])->toEqual($first['t'])
        ->and($record['payloads'][1]['t'])->toBeGreaterThanOrEqual($first['t'])
        ->and(LensInspector::queryBody($record, $second['id'])['query']['sql'])->toBe('select 8 as v')
        ->and(LensContext::render($record, $first['id']))->toContain("item {$first['id']}")->toContain('select 7 as v');

    $this->artisan('lens:context', ['id' => 'rec_live', '--item' => $second['id']])->expectsOutputToContain('select 8 as v')->assertSuccessful();
    $this->artisan('lens:queries', ['id' => 'rec_live'])->expectsOutputToContain('select ? as v')->assertSuccessful();
});

it('prints the path of a trace, and who called the dump it is chained to', function () {
    $snippet = [
        ['file' => base_path('app/Services/Price.php'), 'line' => 16, 'route' => 'App\Services\Price:total', 'snippet' => [16 => 'ds()->trace();']],
        ['file' => base_path('vendor/laravel/framework/Route.php'), 'line' => 276, 'route' => 'Route:run', 'snippet' => []],
        ['file' => base_path('app/Actions/Order.php'), 'line' => 17, 'route' => 'App\Actions\Order:handle', 'snippet' => []],
    ];
    LensStore::appendBackend(contextRecord('rec_trace', [
        ['id' => 't1', 'type' => 'trace', 'body' => [], 'snippet' => $snippet],
        contextDump('d1', 5000) + ['snippet' => $snippet],
    ]));

    expect(LensContext::render(LensInspector::find('rec_trace')))
        ->toContain("## Trace · item t1\n```\napp/Services/Price.php:16 App\\Services\\Price:total\napp/Actions/Order.php:17 App\\Actions\\Order:handle\n```")
        ->toContain("Called from:\n- app/Actions/Order.php:17 App\\Actions\\Order:handle\n")
        ->not->toContain('vendor/laravel')
        ->and(LensWatchRows::dumps([LensInspector::find('rec_trace')])[1]['cells'][1])
        ->toBe('trace: app/Services/Price.php:16 App\Services\Price:total, app/Actions/Order.php:17 App\Actions\Order:handle');
});
