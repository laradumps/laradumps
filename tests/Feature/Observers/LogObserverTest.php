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

it('shows the values of a query as they are, dollar signs, backslashes and question marks included', function () {
    $observer = new LogObserver();

    Lens::begin('0123456789abcdef');
    (new ReflectionMethod($observer, 'onQueryExecuted'))->invoke($observer, new QueryExecuted(
        'select * from users where password = ? and name = ? and age = ? and created_at > ?',
        ['$2y$10$abc', 'who? C:\\1', 30, new DateTimeImmutable('2026-12-22 10:00:00')],
        1.0,
        DB::connection(),
    ));
    Lens::end();

    $queries = (new ReflectionMethod($observer, 'formattedQueries'))->invoke($observer);

    expect($queries[0]['sql'])->toBe("select * from users where password = '\$2y\$10\$abc' and name = 'who? C:\\1' and age = 30 and created_at > '2026-12-22 10:00:00'");
});
