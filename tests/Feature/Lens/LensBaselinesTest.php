<?php

use Illuminate\Support\Facades\{Config as LaravelConfig, Schema};
use LaraDumps\LaraDumps\LaraDumpsServiceProvider;
use LaraDumps\LaraDumps\Lens\{Lens, LensBaselines, LensGit, LensInspector, LensStore};

beforeEach(function () {
    LaravelConfig::set('app.key', 'base64:J25zZWRlc2VjdXJlMTIzNDU2Nzg5MDEyMzQ1Njc4OTA=');
    $this->withCredentials()->withUnencryptedCookie(Lens::BROWSER_COOKIE, LENS_BROWSER);
    $this->tempDir = sys_get_temp_dir().'/laradumps_lens_base_'.bin2hex(random_bytes(6));
    @mkdir($this->tempDir, 0700, true);
    LensStore::setStorageDir($this->tempDir);

    (new LaraDumpsServiceProvider(app()))->registerLensRoutes();
});

afterEach(function () {
    lensRemoveTree($this->tempDir);
    LensStore::setStorageDir(null);
});

function lensRemoveTree(string $dir): void
{
    foreach (is_dir($dir) ? scandir($dir) ?: [] : [] as $file) {
        if ($file === '.' || $file === '..') {
            continue;
        }

        is_dir($dir.'/'.$file) ? lensRemoveTree($dir.'/'.$file) : @unlink($dir.'/'.$file);
    }

    @rmdir($dir);
}

function lensQuery(string $id, string $sql, string $pattern, float $time, string $file = '/app/OrderController.php', int $line = 31): array
{
    return ['id' => $id, 'type' => 'queries', 'src' => ['file' => $file, 'line' => $line], 'body' => ['connectionName' => null, 'query' => ['sql' => $sql, 'pattern' => $pattern, 'time' => $time]]];
}

function lensRoutedRecord(string $id, array $payloads = [], ?string $commit = 'aaa', array $extra = []): array
{
    return $extra + [
        'id' => $id,
        'kind' => 'page',
        'method' => 'GET',
        'path' => '/orders?page=2',
        'route_uri' => 'orders',
        'action' => 'App\Http\Controllers\OrderController@index',
        'git' => ['branch' => 'main', 'commit' => $commit],
        'status' => 200,
        'duration_ms' => 182.0,
        'memory' => 1000,
        'started_at' => microtime(true),
        'payloads' => $payloads,
        'dropped' => 0,
        'summary' => ['queries' => count($payloads), 'n_plus_one' => 1, 'duplicates' => 0, 'query_ms' => 3.0, 'overflow' => ['queries' => 2], 'overflow_query_ms' => 1.5],
        'timeline' => [['label' => 'Bootstrap', 'start' => 0, 'ms' => 40]],
    ];
}

it('reads the branch and commit from .git, packed refs, a detached head and a worktree', function () {
    $sha = str_repeat('a', 40);
    $other = str_repeat('b', 40);
    $repo = $this->tempDir.'/repo';
    @mkdir($repo.'/.git/refs/heads/feat', 0700, true);
    file_put_contents($repo.'/.git/HEAD', "ref: refs/heads/feat/orders\n");
    file_put_contents($repo.'/.git/refs/heads/feat/orders', $sha."\n");

    expect(LensGit::head($repo))->toBe(['branch' => 'feat/orders', 'commit' => $sha]);

    file_put_contents($repo.'/.git/HEAD', "ref: refs/heads/main\n");
    file_put_contents($repo.'/.git/packed-refs', "# pack-refs\n$other refs/heads/main\n");
    expect(LensGit::head($repo))->toBe(['branch' => 'main', 'commit' => $other]);

    file_put_contents($repo.'/.git/HEAD', $sha."\n");
    expect(LensGit::head($repo))->toBe(['branch' => null, 'commit' => $sha]);

    $tree = $this->tempDir.'/tree';
    @mkdir($tree, 0700, true);
    @mkdir($repo.'/.git/worktrees/tree', 0700, true);
    file_put_contents($tree.'/.git', 'gitdir: '.$repo."/.git/worktrees/tree\n");
    file_put_contents($repo.'/.git/worktrees/tree/HEAD', "ref: refs/heads/main\n");
    file_put_contents($repo.'/.git/worktrees/tree/commondir', "../..\n");
    expect(LensGit::head($tree))->toBe(['branch' => 'main', 'commit' => $other]);

    expect(LensGit::head($this->tempDir.'/nothing'))->toBeNull();
});

it('groups queries by SQL shape and flags an N+1 when the values differ', function () {
    $shapes = LensBaselines::shapes([
        lensQuery('q1', 'select * from items where order_id = 1', 'select * from items where order_id = ?', 1.0),
        lensQuery('q2', 'select * from items where order_id = 2', 'select * from items where order_id = ?', 1.5),
        lensQuery('q3', 'select * from orders', 'select * from orders', 4.0),
        lensQuery('q4', 'select * from orders', 'select * from orders', 4.0),
        ['id' => 't', 'type' => 'queries', 'body' => ['transaction' => 'begin', 'query' => ['sql' => 'begin', 'pattern' => 'begin']]],
        ['id' => 'd', 'type' => 'dump', 'body' => []],
    ]);

    expect($shapes)->toBe([
        ['sql' => 'select * from items where order_id = ?', 'count' => 2, 'ms' => 2.5, 'n_plus_one' => true, 'file' => '/app/OrderController.php', 'line' => 31, 'payload' => 'q1'],
        ['sql' => 'select * from orders', 'count' => 2, 'ms' => 8.0, 'n_plus_one' => false, 'file' => '/app/OrderController.php', 'line' => 31, 'payload' => 'q3'],
    ]);
});

it('flags a shape as N+1 only when one call site repeats it', function () {
    $at = function (string $id, string $value, string $site): array {
        $query = lensQuery($id, "select * from entries where started_at >= '{$value}'", 'select * from entries where started_at >= ?', 1.0);
        $query['body']['query']['site'] = $site;

        return $query;
    };

    expect(LensBaselines::shapes([$at('q1', '2026-12-01', 'current'), $at('q2', '2026-11-01', 'previous')])[0]['n_plus_one'])->toBeFalse()
        ->and(LensBaselines::shapes([$at('q1', '2026-12-01', 'loop'), $at('q2', '2026-12-02', 'loop')])[0]['n_plus_one'])->toBeTrue();
});

it('keys a baseline by method and route, never for a job or a request without a route', function () {
    expect(LensBaselines::keyOf(lensRoutedRecord('r')))->toBe('GET /orders')
        ->and(LensBaselines::keyOf(lensRoutedRecord('r', extra: ['route_uri' => '/'])))->toBe('GET /')
        ->and(LensBaselines::keyOf(lensRoutedRecord('r', extra: ['route_uri' => null])))->toBeNull()
        ->and(LensBaselines::keyOf(lensRoutedRecord('r', extra: ['kind' => 'job'])))->toBeNull();
});

it('marks the first run after a commit change as cold and warms a cold baseline on its own commit', function () {
    expect(LensBaselines::observe(lensRoutedRecord('r1', commit: 'aaa')))->toBeTrue()
        ->and(LensBaselines::observe(lensRoutedRecord('r2', commit: 'aaa')))->toBeFalse()
        ->and(LensBaselines::observe(lensRoutedRecord('r3', commit: 'bbb')))->toBeTrue()
        ->and(LensBaselines::observe(lensRoutedRecord('r4', commit: 'bbb')))->toBeFalse();

    LensBaselines::save(lensRoutedRecord('cold', commit: 'bbb', extra: ['cold' => true, 'duration_ms' => 900.0]), 'main');
    expect(LensBaselines::all()['GET /orders']['cold'])->toBeTrue();

    LensBaselines::observe(lensRoutedRecord('warm', commit: 'bbb', extra: ['duration_ms' => 180.0]));

    $baseline = LensBaselines::all()['GET /orders'];
    expect($baseline['cold'])->toBeFalse()
        ->and($baseline['duration_ms'])->toBe(180)
        ->and($baseline['record_id'])->toBe('cold')
        ->and($baseline['name'])->toBe('main');
});

it('saves, lists, renames and removes a baseline from a stored record, only with the page token', function () {
    $page = bin2hex(random_bytes(16));
    $token = Lens::token($page, LENS_BROWSER);
    LensStore::append($page, lensRoutedRecord('rec_a', [
        lensQuery('q1', 'select * from items where order_id = 1', 'select * from items where order_id = ?', 1.0),
    ]));
    LensStore::append($page, lensRoutedRecord('rec_b', extra: ['route_uri' => null]));

    $this->postJson("/_laradumps/lens/pages/$page/baselines?token=wrong", ['record' => 'rec_a'])->assertNotFound();
    $this->postJson("/_laradumps/lens/pages/$page/baselines?token=$token", ['record' => 'missing'])->assertNotFound();
    $this->postJson("/_laradumps/lens/pages/$page/baselines?token=$token", ['record' => 'rec_b'])->assertStatus(422);

    $saved = $this->postJson("/_laradumps/lens/pages/$page/baselines?token=$token", ['record' => 'rec_a'])->assertOk()->json();
    expect($saved['baseline'])->toMatchArray([
        'key' => 'GET /orders',
        'name' => 'main',
        'record_id' => 'rec_a',
        'queries' => 3,
        'query_ms' => 4.5,
        'git' => ['branch' => 'main', 'commit' => 'aaa'],
    ])->and($saved['baseline']['shapes'][0]['count'])->toBe(1);

    $this->patchJson("/_laradumps/lens/pages/$page/baselines?token=$token", ['key' => 'GET /orders', 'name' => str_repeat('x', 80)])->assertOk();
    $list = $this->get("/_laradumps/lens/pages/$page/baselines?token=$token")->assertOk()->json('baselines');
    expect($list)->toHaveCount(1)->and($list[0]['name'])->toBe(str_repeat('x', 60));

    $this->deleteJson("/_laradumps/lens/pages/$page/baselines?token=$token&key=".urlencode('GET /orders'))->assertOk()->assertJson(['baselines' => []]);
});

function lensCompareFixture(string $appFile): string
{
    Schema::create('lens_orders', function ($table) {
        $table->id();
        $table->string('status')->index();
    });
    file_put_contents($appFile, implode("\n", ['<?php', '', 'one();', 'two();', 'three();', 'four();', 'five();', 'six();', 'seven();']));

    $page = bin2hex(random_bytes(16));
    LensStore::append($page, lensRoutedRecord('rec_a', [
        lensQuery('q1', "select * from lens_orders where status = 'paid'", 'select * from lens_orders where status = ?', 1.0, $appFile, 5),
    ]));
    LensBaselines::save(LensStore::get($page)['requests'][0], 'main');
    LensStore::append($page, lensRoutedRecord('rec_b', [
        lensQuery('q2', "select * from lens_orders where status = 'paid'", 'select * from lens_orders where status = ?', 30.0, $appFile, 5),
        lensQuery('q3', 'select * from customers where id = 1', 'select * from customers where id = ?', 1.0, '/etc/hosts', 1),
        lensQuery('q4', 'select * from customers where id = 2', 'select * from customers where id = ?', 1.0, '/etc/hosts', 1),
    ], commit: 'bbb'));

    return $page;
}

it('writes the compare brief on the server, with app code only, the plan of a slower query and the commands to dig further', function () {
    $appFile = base_path('app/LensSnippetProbe.php');

    try {
        $page = lensCompareFixture($appFile);
        $token = Lens::token($page, LENS_BROWSER);

        $markdown = $this->get("/_laradumps/lens/pages/$page/compare/rec_b?token=$token")->assertOk()->json('markdown');

        expect($markdown)->toStartWith('# Lens: GET /orders regressed vs main')
            ->toContain('| Queries | 3 | 5 (+2) |')
            ->toContain('New N+1: ×2')
            ->toContain('Runs from /etc/hosts:1')
            ->toContain("Runs from app/LensSnippetProbe.php:5:\n```php\n   2   \n   3   one();")
            ->toContain('   5 > three();')
            ->toContain('EXPLAIN: ')
            ->toContain('Indexes on `lens_orders`: ')
            ->toContain('## Done when')
            ->toContain('`php artisan lens:queries rec_b --shape=N --explain`')
            ->toContain('`php artisan lens:compare "GET /orders"`');

        $this->get("/_laradumps/lens/pages/$page/compare/rec_b?token=wrong")->assertNotFound();
        LensBaselines::remove('GET /orders');
        $this->get("/_laradumps/lens/pages/$page/compare/rec_b?token=$token")->assertNotFound();
    } finally {
        @unlink($appFile);
    }
});

it('gives an AI the same data from artisan: requests, queries by shape, one shape with its plan, and the compare', function () {
    $appFile = base_path('app/LensSnippetProbe.php');

    try {
        lensCompareFixture($appFile);

        $this->artisan('lens:requests')->expectsOutputToContain('rec_b')->expectsOutputToContain('rec_a')->assertSuccessful();
        $this->artisan('lens:requests', ['--route' => 'GET /nothing'])->expectsOutputToContain('No requests match')->assertSuccessful();

        $this->artisan('lens:queries', ['id' => 'rec_b'])
            ->expectsOutputToContain('#1  ×2  2 ms  N+1')
            ->expectsOutputToContain('select * from customers where id = ?')
            ->assertSuccessful();

        $this->artisan('lens:queries', ['id' => 'rec_b', '--shape' => '2', '--explain' => true])
            ->expectsOutputToContain("Example: select * from lens_orders where status = 'paid'")
            ->expectsOutputToContain('   5 > three();')
            ->expectsOutputToContain('Indexes on `lens_orders`')
            ->assertSuccessful();

        $this->artisan('lens:queries', ['id' => 'missing'])->assertFailed();

        $this->artisan('lens:compare', ['route' => '/orders'])
            ->expectsOutputToContain('# Lens: GET /orders regressed vs main')
            ->assertExitCode(2);

        $this->artisan('lens:compare', ['route' => 'POST /orders'])->expectsOutputToContain('Saved: GET /orders')->assertFailed();
    } finally {
        @unlink($appFile);
    }
});

it('compares only a run made after the baseline', function () {
    $appFile = base_path('app/LensSnippetProbe.php');

    try {
        lensCompareFixture($appFile);
        $newest = collect(LensInspector::records())->firstWhere('id', 'rec_b');
        LensBaselines::save($newest, 'main');

        $this->artisan('lens:compare', ['route' => '/orders'])->expectsOutputToContain('No run of GET /orders after the baseline')->assertFailed();
    } finally {
        @unlink($appFile);
    }
});

it('compares SQL shapes without the literals Eloquent inlines', function (string $sql, string $shape) {
    expect(LensBaselines::normalize($sql))->toBe($shape);
})->with([
    'integer in list' => ['select * from `tags` where `tags`.`media_id` in (1, 2, 3, 4)', 'select * from `tags` where `tags`.`media_id` in (?)'],
    'single key' => ['select * from `tags` where `tags`.`media_id` in (32)', 'select * from `tags` where `tags`.`media_id` in (?)'],
    'bound list' => ['select * from `users` where `id` in (?, ?, ?) limit 10 offset 20', 'select * from `users` where `id` in (?) limit ? offset ?'],
    'strings' => ["select * from `t` where `a` = 'it''s' and `b` = 'x'", 'select * from `t` where `a` = ? and `b` = ?'],
    'identifiers keep digits' => ['select `t1`.`col2`, `oauth2_clients`.* from `t1` where `t1`.`x` = 5.5', 'select `t1`.`col2`, `oauth2_clients`.* from `t1` where `t1`.`x` = ?'],
    'multi row insert' => ['insert into `t` (`a`, `b`) values (?, ?), (?, ?), (?, ?)', 'insert into `t` (`a`, `b`) values (?)'],
    'pgsql placeholders' => ['select * from "t" where "a" = $1', 'select * from "t" where "a" = $1'],
]);

it('folds queries past the cap into the shapes, so a compare sees every query', function () {
    $shapes = LensBaselines::shapes(
        [lensQuery('q1', 'select * from items where id in (1, 2)', 'select * from items where id in (1, 2)', 1.0)],
        [['sql' => 'select * from items where id in (?)', 'count' => 3, 'ms' => 2.5], ['sql' => 'select 1', 'count' => 1, 'ms' => 0.5]]
    );

    expect($shapes)->toBe([
        ['sql' => 'select * from items where id in (?)', 'count' => 4, 'ms' => 3.5, 'n_plus_one' => false, 'file' => '/app/OrderController.php', 'line' => 31, 'payload' => 'q1'],
        ['sql' => 'select 1', 'count' => 1, 'ms' => 0.5, 'n_plus_one' => false, 'file' => null, 'line' => null, 'payload' => null],
    ]);
});

it('lists backend records next to page requests', function () {
    LensStore::appendBackend(['id' => 'be_cmd', 'kind' => 'command', 'method' => 'ARTISAN', 'path' => 'app:sync', 'status' => 200, 'started_at' => microtime(true), 'payloads' => []]);

    expect(collect(LensInspector::records())->firstWhere('id', 'be_cmd'))->toMatchArray(['page' => 'backend', 'path' => 'app:sync'])
        ->and(LensInspector::find('be_cmd'))->not->toBeNull();

    $this->artisan('lens:requests')->expectsOutputToContain('app:sync')->assertSuccessful();
});

it('marks duplicate and slow shapes in lens:queries', function () {
    LensStore::appendBackend(lensRoutedRecord('rec_flags', [
        lensQuery('q1', 'select * from orders where id = 1', 'select * from orders where id = ?', 1.0),
        lensQuery('q2', 'select * from orders where id = 1', 'select * from orders where id = ?', 1.0),
        lensQuery('q3', 'select sleep(0.15)', 'select sleep(?)', 150.0, line: 40),
    ], extra: ['summary' => ['queries' => 3, 'n_plus_one' => 0, 'duplicates' => 2, 'query_ms' => 152.0]]));

    $this->artisan('lens:queries', ['id' => 'rec_flags'])
        ->expectsOutputToContain('3 queries in 2 shapes')
        ->expectsOutputToContain('#1  ×2  2 ms  DUPLICATE')
        ->expectsOutputToContain('#2  ×1  150 ms  SLOW')
        ->assertSuccessful();
});
