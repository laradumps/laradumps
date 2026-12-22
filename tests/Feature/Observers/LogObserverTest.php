<?php

use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use LaraDumps\LaraDumps\Lens\Lens;
use LaraDumps\LaraDumps\Observers\LogObserver;

it('redacts credentials from the request headers and body it sends with a log', function () {
    $request = Request::create('/login', 'POST', ['email' => 'ana@example.com', 'password' => 'hunter2'], server: [
        'HTTP_COOKIE' => 'laravel_session=abc',
        'HTTP_AUTHORIZATION' => 'Bearer secret-token',
        'HTTP_X_CSRF_TOKEN' => 'csrf',
        'HTTP_ACCEPT' => 'text/html',
    ]);
    app()->instance('request', $request);

    $observer = new LogObserver();
    $call = fn (string $method) => (new ReflectionMethod($observer, $method))->invoke($observer);

    $headers = $call('requestHeaders');
    $body = $call('requestBody');

    expect($headers['cookie'])->toBe('[redacted]')
        ->and($headers['authorization'])->toBe('[redacted]')
        ->and($headers['x-csrf-token'])->toBe('[redacted]')
        ->and($headers['accept'])->toBe('text/html')
        ->and($body)->toContain('ana@example.com')
        ->not->toContain('hunter2');
});

it('keeps only the latest queries of a long command', function () {
    $observer = new LogObserver();
    $record = new ReflectionMethod($observer, 'onQueryExecuted');

    Lens::begin('0123456789abcdef');
    foreach (range(1, 250) as $number) {
        $record->invoke($observer, new QueryExecuted('select '.$number, [], 1.0, DB::connection()));
    }
    Lens::end();

    $queries = (new ReflectionProperty($observer, 'queries'))->getValue($observer);

    expect($queries)->toHaveCount(100)
        ->and($queries[0]['sql'])->toBe('select 151')
        ->and($queries[99]['sql'])->toBe('select 250');
});
