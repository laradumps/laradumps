<?php

use Illuminate\Foundation\DevCommands;
use LaraDumps\LaraDumps\Lens\{LensDevTab, LensStore, LensWatchFeed, LensWatchFrame, LensWatchScreen};
use LaraDumps\LaraDumpsCore\Actions\WireEncoder;
use Laravel\Prompts\Key;

beforeEach(function () {
    $this->tempDir = sys_get_temp_dir().'/laradumps_lens_watch_'.bin2hex(random_bytes(6));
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

function watchQuery(string $id, string $sql, string $pattern, int $line = 27): array
{
    return ['id' => $id, 'type' => 'queries', 'src' => ['file' => '/app/OrderResource.php', 'line' => $line], 'body' => ['connectionName' => null, 'query' => ['sql' => $sql, 'pattern' => $pattern, 'time' => 2.5], 'trace' => [['file' => '/app/OrderResource.php', 'line' => $line]]]];
}

function watchRecord(string $id, array $payloads, array $extra = []): array
{
    return $extra + [
        'id' => $id,
        'kind' => 'page',
        'method' => 'GET',
        'path' => '/orders',
        'route_uri' => 'orders',
        'action' => 'App\Http\Controllers\OrderController@index',
        'status' => 200,
        'duration_ms' => 142.4,
        'started_at' => microtime(true),
        'payloads' => $payloads,
        'dropped' => 0,
        'summary' => ['queries' => count($payloads), 'query_ms' => 5.0, 'n_plus_one' => 0, 'dumps' => 0],
    ];
}

function watchFixture(): void
{
    LensStore::appendBackend(watchRecord('rec_ok', [watchQuery('q0', 'select * from users where id = 1', 'select * from users where id = ?')], ['started_at' => microtime(true) - 30, 'path' => '/users/1']));
    LensStore::appendBackend(watchRecord('rec_slow', [
        watchQuery('q1', 'select * from items where order_id = 1', 'select * from items where order_id = ?'),
        watchQuery('q2', 'select * from items where order_id = 2', 'select * from items where order_id = ?'),
        ['id' => 'd1', 'type' => 'dump', 'src' => ['file' => '/app/OrderController.php', 'line' => 12], 'body' => ['dump' => WireEncoder::encode(['total' => 9.5, 'password' => 'hunter2'], true)[0], 'variable_name' => '$order']],
    ], ['status' => 500, 'summary' => ['queries' => 2, 'query_ms' => 5.0, 'n_plus_one' => 1, 'dumps' => 1]]));
}

it('builds one list per tab, newest first, with problems marked', function () {
    watchFixture();

    $data = LensWatchFeed::snapshot();

    expect(array_column($data['requests'], 'id'))->toBe(['rec_slow', 'rec_ok'])
        ->and($data['requests'][0]['problem'])->toBeTrue()
        ->and($data['requests'][0]['cells'][5])->toBe('N+1 ×1')
        ->and($data['requests'][1]['problem'])->toBeFalse()
        ->and($data['requests'][0]['detail'])->toContain('Problems: N+1 ×1, status 500')
        ->and($data['queries'][0]['cells'])->toBe(['2', '5', 'select * from items where order_id = ?', '/app/OrderResource.php:27'])
        ->and($data['queries'][0]['problem'])->toBeTrue()
        ->and($data['dumps'][0]['cells'][1])->toContain('total => 9.5')
        ->and(implode("\n", $data['dumps'][0]['detail']))->not->toContain('hunter2');

    expect(array_column(LensWatchFeed::snapshot('rec_ok')['queries'], 'id'))->toBe(['rec_ok']);
});

it('flags only 5xx statuses and dates records from another day', function () {
    $yesterday = strtotime('yesterday 18:44:02');
    LensStore::appendBackend(watchRecord('rec_404', [], ['status' => 404, 'started_at' => $yesterday]));

    $row = LensWatchFeed::snapshot()['requests'][0];

    expect($row['problem'])->toBeFalse()
        ->and($row['cells'][0])->toBe(date('M j', $yesterday))
        ->and($row['detail'][1])->toBe('id rec_404 · '.date('Y-m-d H:i:s', $yesterday))
        ->and(LensWatchFeed::line(watchRecord('rec_404', [], ['started_at' => $yesterday])))->toStartWith(date('M j H:i:s', $yesterday).'  GET');
});

it('lists jobs from their status lines and records', function () {
    LensStore::appendBackend(watchRecord('aaaaaaaaaaaaaaaa', []));
    LensStore::appendJob('aaaaaaaaaaaaaaaa', ['job_id' => 'job-1', 'status' => 'Processing', 'at' => microtime(true), 'exception' => '', 'record_id' => 'bbbbbbbbbbbbbbbb']);
    LensStore::appendJob('aaaaaaaaaaaaaaaa', ['job_id' => 'job-1', 'status' => 'Failed', 'at' => microtime(true), 'exception' => 'Mail server down', 'record_id' => 'bbbbbbbbbbbbbbbb'], [
        'id' => 'bbbbbbbbbbbbbbbb', 'kind' => 'job', 'method' => 'JOB', 'path' => 'App\Jobs\SendInvoice', 'route' => 'default', 'status' => 500, 'duration_ms' => 31.2, 'started_at' => microtime(true), 'parent' => 'aaaaaaaaaaaaaaaa', 'job_id' => 'job-1', 'payloads' => [], 'dropped' => 0,
    ]);

    $jobs = LensWatchFeed::snapshot()['jobs'];

    expect($jobs)->toHaveCount(1)
        ->and(array_slice($jobs[0]['cells'], 1))->toBe(['App\Jobs\SendInvoice', 'Failed', '31.2', 'aaaaaaaaaaaaaaaa'])
        ->and($jobs[0]['problem'])->toBeTrue()
        ->and($jobs[0]['id'])->toBe('aaaaaaaaaaaaaaaa')
        ->and($jobs[0]['detail'])->toContain('Mail server down');
});

it('prints the backlog once, then only new requests, as escaped lines', function () {
    watchFixture();
    $seen = [];

    $first = LensWatchFeed::fresh($seen);
    expect($first)->toHaveCount(2)
        ->and($first[0])->toContain('GET /users/1  200')
        ->and($first[1])->toContain('GET /orders  500  142 ms  2 q  <fg=yellow>N+1 ×1, status 500</>  → php artisan lens:context rec_slow')
        ->and(LensWatchFeed::fresh($seen))->toBe([]);

    LensStore::appendBackend(watchRecord('rec_new', [], ['path' => "/x<error>\e[2J"]));
    expect(LensWatchFeed::fresh($seen))->toHaveCount(1)
        ->and(LensWatchFeed::fresh($seen))->toBe([]);

    $line = LensWatchFeed::line(watchRecord('rec_tag', [], ['path' => "/x<error>\e[2J"]));
    expect($line)->toContain('/x\\<error\\>')->not->toContain("\e");
});

it('runs lens:watch --once in line mode', function () {
    watchFixture();

    $this->artisan('lens:watch', ['--once' => true])
        ->expectsOutputToContain('LaraDumps Lens is watching')
        ->expectsOutputToContain('→ php artisan lens:context rec_slow')
        ->assertSuccessful();
});

it('moves between tabs, opens the queries of a request, filters and copies', function () {
    watchFixture();
    $screen = new LensWatchScreen(LensWatchFeed::snapshot(...));
    $screen->refresh();

    expect($screen->selected()['id'])->toBe('rec_slow');

    $screen->key(Key::DOWN);
    expect($screen->selected()['id'])->toBe('rec_ok');

    $screen->key(Key::ENTER);
    expect($screen->tab)->toBe('queries')
        ->and($screen->queriesOf)->toBe('rec_ok')
        ->and($screen->rows())->toHaveCount(1);

    $screen->key(Key::ESCAPE);
    expect($screen->queriesOf)->toBeNull()->and($screen->rows())->toHaveCount(2);

    $screen->key('1');
    $screen->key('p');
    expect(array_column($screen->rows(), 'id'))->toBe(['rec_slow']);

    $screen->key('p');
    $screen->key('/');
    foreach (['u', 's', 'e', 'r'] as $char) {
        $screen->key($char);
    }
    $screen->key(Key::ENTER);
    expect($screen->searching)->toBeFalse()
        ->and(array_column($screen->rows(), 'id'))->toBe(['rec_ok'])
        ->and($screen->key('q'))->toBeFalse();

    $screen->key('c');
    expect($screen->copy)->toBe('php artisan lens:context rec_ok')
        ->and($screen->flash)->toBe('Copied: php artisan lens:context rec_ok');

    $screen->key(Key::TAB);
    expect($screen->tab)->toBe('queries');
    $screen->key(Key::SHIFT_TAB);
    $screen->key(Key::SHIFT_TAB);
    expect($screen->tab)->toBe('dumps')
        ->and($screen->key(Key::CTRL_C))->toBeFalse();
});

it('draws a frame that fits the terminal, side by side or stacked', function (int $cols) {
    watchFixture();
    $screen = new LensWatchScreen(LensWatchFeed::snapshot(...));
    $screen->refresh();

    $frame = (new LensWatchFrame($screen))->render($cols, 24, 'Shop');
    $lines = explode("\n", $frame);
    $plain = array_map(fn (string $line): string => (string) preg_replace('/\e\[[0-9;?]*[A-Za-z]/', '', $line), $lines);

    expect($lines)->toHaveCount(24)
        ->and($plain[0])->toContain('LaraDumps Lens · Shop · live')
        ->and($plain[1])->toContain('1 Requests 2')->toContain('4 Dumps 1')
        ->and(implode("\n", $plain))->toContain('GET /orders')->toContain('q quit');

    foreach ($plain as $line) {
        expect(mb_strwidth($line))->toBeLessThanOrEqual($cols);
    }

    if ($cols === 120) {
        expect(implode("\n", $plain))->toContain('│ rec_slow');
    }
})->with([80, 120, 140]);

it('adds a lens tab to php artisan dev unless lens.dev_tab is false', function () {
    if (! class_exists(DevCommands::class)) {
        $this->markTestSkipped('php artisan dev needs Laravel 13.');
    }

    $commands = new ReflectionProperty(DevCommands::class, 'commands');
    $before = $commands->getValue();

    try {
        $commands->setValue(null, []);
        withLensYaml('    queries: true', LensDevTab::register(...));
        $lens = collect(DevCommands::commands())->firstWhere('name', 'lens');
        expect($lens['command'] ?? null)->toBe('php artisan lens:watch');

        $commands->setValue(null, []);
        withLensYaml("    queries: true\n  dev_tab: false", LensDevTab::register(...));
        expect(collect(DevCommands::commands())->firstWhere('name', 'lens'))->toBeNull();
    } finally {
        $commands->setValue(null, $before);
    }
});
