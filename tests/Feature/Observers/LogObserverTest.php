<?php

use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{DB, Log};
use LaraDumps\LaraDumps\Lens\Lens;
use LaraDumps\LaraDumps\Observers\LogObserver;
use LaraDumps\LaraDumpsCore\Actions\Config;
use LaraDumps\LaraDumpsCore\Dispatcher\Buffer;

function exceptionAt(array $thrown, array $trace): RuntimeException
{
    $exception = new RuntimeException('boom');

    foreach ([...$thrown, 'trace' => $trace] as $property => $value) {
        (new ReflectionProperty(Exception::class, $property))->setValue($exception, $value);
    }

    return $exception;
}

function loggedSource(Closure $log, bool $desktop): ?array
{
    $cache = new ReflectionProperty(Config::class, 'cachedContent');
    Config::get('app');
    $config = $cache->getValue();

    try {
        $cache->setValue(null, ['app' => ['in_testing' => $desktop, 'observers' => ['logs' => ['enabled' => true, 'error' => true, 'info' => true]]]]);
        (new ReflectionProperty(Lens::class, 'enabledCache'))->setValue(null, true);
        app(LogObserver::class)->register();

        Buffer::reset();
        Lens::begin('0123456789abcdef');
        $log();
        $item = collect(Lens::end()['payloads'])->firstWhere('type', 'log_application');

        expect(Buffer::pending())->toHaveCount($desktop ? 1 : 0);

        return $item['src'] ?? null;
    } finally {
        Buffer::reset();
        Lens::resetEnabledCache();
        $cache->setValue(null, $config);
    }
}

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

it('points a logged exception at the app line that failed, not at the line that logged it', function (bool $desktop) {
    $line = __LINE__ + 1;
    $exception = new RuntimeException('boom');

    $source = loggedSource(fn () => Log::error('boom', ['exception' => $exception]), $desktop);

    expect($source['file'])->toEndWith('LogObserverTest.php')
        ->and($source['line'])->toBe($line);
})->with(['desktop app' => true, 'Lens only' => false]);

it('points an exception thrown inside vendor at the app line that called it', function (bool $desktop) {
    $exception = exceptionAt(['file' => base_path('vendor/acme/http/src/Client.php'), 'line' => 80], [
        ['file' => base_path('vendor/acme/http/src/Pool.php'), 'line' => 12, 'function' => 'send'],
        ['file' => base_path('app/Http/Controllers/RefundController.php'), 'line' => 14, 'function' => 'get'],
        ['file' => base_path('public/index.php'), 'line' => 17, 'function' => 'handleRequest'],
    ]);

    $source = loggedSource(fn () => Log::error('boom', ['exception' => $exception]), $desktop);

    expect($source['file'])->toEndWith('app/Http/Controllers/RefundController.php')
        ->and($source['line'])->toBe(14);
})->with(['desktop app' => true, 'Lens only' => false]);

it('points an exception with no app frame at where it was thrown, not at public/index.php', function (bool $desktop) {
    $exception = exceptionAt(['file' => base_path('vendor/laravel/framework/src/Illuminate/Support/helpers.php'), 'line' => 40], [
        ['file' => base_path('vendor/laravel/framework/src/Illuminate/Routing/Router.php'), 'line' => 763, 'function' => 'match'],
        ['file' => base_path('public/index.php'), 'line' => 17, 'function' => 'handleRequest'],
    ]);

    $source = loggedSource(fn () => Log::error('boom', ['exception' => $exception]), $desktop);

    expect($source['file'])->toEndWith('Illuminate/Support/helpers.php')
        ->and($source['line'])->toBe(40);
})->with(['desktop app' => true, 'Lens only' => false]);

it('points a plain log at the line that called it', function () {
    $file = tempnam(sys_get_temp_dir(), 'ld_log_');
    file_put_contents($file, "<?php\n\nreturn fn () => Illuminate\\Support\\Facades\\Log::info('paid');\n");

    try {
        $source = loggedSource(require $file, desktop: true);
    } finally {
        unlink($file);
    }

    expect($source['file'])->toEndWith(basename($file))
        ->and($source['line'])->toBe(3);
});
