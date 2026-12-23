<?php

use Brain\Actions\Events\Processing;
use Illuminate\Support\Facades\{DB, Http};
use LaraDumps\LaraDumps\Lens\Lens;
use LaraDumps\LaraDumps\Observers\{BrainObserver, HttpClientObserver, QueryObserver};
use LaraDumps\LaraDumps\Support\JobContext;
use LaraDumps\LaraDumpsCore\Dispatcher\Capture;
use LaraDumps\LaraDumpsCore\LaraDumps;

require_once __DIR__.'/../../Fixtures/Brain/Processing.php';

afterEach(function () {
    Lens::end();
    Lens::resetEnabledCache();
    Capture::reset();
    JobContext::clear();
    putenv('LARADUMPS_LENS');
});

it('captures an observer-off query once, before Lens stores it', function () {
    app(QueryObserver::class)->disable();

    $captured = [];
    Capture::addSink(function (array $item) use (&$captured) {
        $captured[] = $item;
    });

    Lens::begin('req_capture');
    DB::select('select 1');
    $stored = Lens::end()['payloads'];

    expect($captured)->toHaveCount(1)
        ->and(array_map(fn (array $payload): array => array_diff_key($payload, ['t' => true]), $stored))->toBe($captured);
});

it('stores a lens-only query with the same shape the send path builds, without a build step at end', function () {
    app(QueryObserver::class)->disable();

    $captured = [];
    Capture::addSink(function (array $item) use (&$captured) {
        $captured[] = $item;
    });
    Lens::begin('req_shape_sent');
    DB::select('select ? as v', [7]);
    $sent = Lens::end()['payloads'][0];

    Capture::reset();
    Capture::addSink(fn (array $item) => Lens::record($item), 'lens');
    Lens::begin('req_shape_lens');
    DB::select('select ? as v', [7]);
    $stored = Lens::end()['payloads'][0];

    expect(array_keys($stored['body']))->toEqualCanonicalizing(array_keys($sent['body']))
        ->and(array_keys($stored['body']['query']))->toEqualCanonicalizing(array_keys($sent['body']['query']))
        ->and($stored['body']['query']['sql'])->toBe('select 7 as v')
        ->and($stored['body']['query']['bindings'])->toBe([7])
        ->and($stored['src']['file'])->toBe($sent['src']['file'])
        ->and($stored['ui'])->toBe(['screen' => 'queries'])
        ->and($stored['at'])->toBeInt()
        ->and($stored['t'])->toBeFloat()
        ->and($stored['id'])->toMatch('/^[a-f0-9]{16}$/')
        ->and($stored)->not->toHaveKey('__build');
});

it('puts the current job on items captured by observers, not just ds() dumps', function () {
    app(QueryObserver::class)->disable();

    Lens::begin('req_job_query');
    JobContext::push('job_1', 'SendInvoice');
    DB::select('select 1');
    JobContext::pop('job_1');

    $query = Lens::end()['payloads'][0];

    expect($query['job'])->toBe(['job_id' => 'job_1', 'display_name' => 'SendInvoice']);
});

it('sends http to the app when the observer is enabled and still records it for Lens', function () {
    Http::fake(['example.test/*' => Http::response(['ok' => true])]);
    app(HttpClientObserver::class)->enable();

    $sent = 0;
    LaraDumps::beforeSend(function () use (&$sent) {
        $sent++;
    });

    Lens::begin('req_app_http');
    Http::get('https://example.test/ping');
    $stored = Lens::end()['payloads'];

    LaraDumps::beforeSend(null);
    app(HttpClientObserver::class)->disable();

    expect($sent)->toBe(2)
        ->and($stored)->toHaveCount(2)
        ->and($stored[0]['body']['call_id'])->toBeString()
        ->and($stored[1]['body']['call_id'])->toBe($stored[0]['body']['call_id']);
});

it('sends brain to the app when the observer is enabled and still records it for Lens', function () {
    app(BrainObserver::class)->enable();

    $sent = 0;
    LaraDumps::beforeSend(function () use (&$sent) {
        $sent++;
    });

    Lens::begin('req_app_brain');
    event(new Processing('App\\Brain\\SendMail', ['to' => 'a']));
    $stored = Lens::end()['payloads'];

    LaraDumps::beforeSend(null);
    app(BrainObserver::class)->disable();

    expect($sent)->toBe(1)
        ->and($stored)->toHaveCount(1)
        ->and($stored[0]['type'])->toBe('brain');
});

it('sends queries to the app when the observer is enabled and still records them for Lens', function () {
    app(QueryObserver::class)->enable();

    $sent = 0;
    LaraDumps::beforeSend(function () use (&$sent) {
        $sent++;
    });

    Lens::begin('req_app_queries');
    DB::select('select 1');
    $stored = Lens::end()['payloads'];

    LaraDumps::beforeSend(null);
    app(QueryObserver::class)->disable();

    expect($sent)->toBe(1)
        ->and($stored)->toHaveCount(1)
        ->and($stored[0]['type'])->toBe('queries');
});

it('records an observer-off query for Lens without going through the send path', function () {
    app(QueryObserver::class)->disable();

    $sent = 0;
    LaraDumps::beforeSend(function () use (&$sent) {
        $sent++;
    });

    Lens::begin('req_no_send');
    DB::select('select 1');
    $stored = Lens::end()['payloads'];

    LaraDumps::beforeSend(null);

    expect($sent)->toBe(0)
        ->and($stored)->toHaveCount(1);
});

it('records an http client call into Lens', function () {
    Http::fake(['example.test/*' => Http::response(['ok' => true])]);

    Lens::begin('req_http');
    Http::withToken('top-secret')->post('https://example.test/orders', ['password' => 'hunter2', 'qty' => 1]);
    $stored = Lens::end()['payloads'];

    $http = array_values(array_filter($stored, fn (array $item) => $item['type'] === 'http'));

    expect(array_column(array_column($http, 'body'), 'phase'))->toBe(['request', 'response'])
        ->and($http[0]['body']['url'])->toBe('https://example.test/orders')
        ->and(json_encode($http))->not->toContain('top-secret')
        ->and(json_encode($http))->not->toContain('hunter2')
        ->and(json_encode($http))->toContain('qty');
});

it('drops a request that never reached terminate when the next Octane request arrives', function () {
    Lens::begin('req_dead');
    event('Laravel\Octane\Events\RequestReceived');

    expect(Lens::recording())->toBeFalse();
});
