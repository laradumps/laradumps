<?php

use Illuminate\Http\Request;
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
