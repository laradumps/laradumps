<?php

use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\{File, Http};
use Illuminate\View\Compilers\{BladeCompiler, Compiler};
use LaraDumps\LaraDumps\LaraDumps;
use LaraDumps\LaraDumps\Observers\{BrainObserver, HttpClientObserver};
use LaraDumps\LaraDumpsCore\Payloads\Payload;

require_once __DIR__.'/../Fixtures/Brain/Processing.php';

function laravelCallersIn(array $files): array
{
    $app = realpath(sys_get_temp_dir()).DIRECTORY_SEPARATOR.'acme-shop-'.bin2hex(random_bytes(4));
    $views = $app.DIRECTORY_SEPARATOR.'storage'.DIRECTORY_SEPARATOR.'views';
    File::makeDirectory($views, recursive: true);
    (new ReflectionProperty(Compiler::class, 'cachePath'))->setValue(app(BladeCompiler::class), $views);

    foreach ($files as $file => $code) {
        File::ensureDirectoryExists(dirname($app.'/'.$file));
        File::put($app.'/'.$file, $code);
    }

    $callers = [];
    $back = getcwd();
    LaraDumps::beforeSend(function (Payload $payload) use (&$callers, $app): void {
        $src = $payload->toArray()['src'];
        $callers[] = str_replace([$app.DIRECTORY_SEPARATOR, $app.'/', '\\'], ['', '', '/'], $src['file']).':'.$src['line'];
    });
    chdir($app);

    try {
        (static fn (): mixed => require $app.DIRECTORY_SEPARATOR.'index.php')();
    } finally {
        chdir($back);
        LaraDumps::beforeSend(null);
        File::deleteDirectory($app);
    }

    return $callers;
}

it('shows the file and line that called ds() in a class of the app', function () {
    expect(laravelCallersIn([
        'index.php' => <<<'APP'
            <?php

            require 'app/LaravelCallerReport.php';
            LaravelCallerReport::run();
            APP,
        'app/LaravelCallerReport.php' => <<<'APP'
            <?php

            class LaravelCallerReport
            {
                public static function run(): void
                {
                    ds('order');
                }
            }
            APP,
    ]))->toBe(['app/LaravelCallerReport.php:7']);
});

it('shows the first app line when the ds() is in a vendor file', function () {
    expect(laravelCallersIn([
        'index.php' => <<<'APP'
            <?php

            require 'vendor/acme/cart/helpers.php';

            laravel_caller_cart_total();
            APP,
        'vendor/acme/cart/helpers.php' => <<<'APP'
            <?php

            function laravel_caller_cart_total(): void
            {
                ds('from vendor');
            }
            APP,
    ]))->toBe(['index.php:5']);
});

it('shows the line inside a serialized closure', function () {
    expect(laravelCallersIn(['index.php' => <<<'APP'
        <?php

        use Laravel\SerializableClosure\SerializableClosure;

        $job = function (): void {
            $total = 10;

            ds($total);
        };

        unserialize(serialize(new SerializableClosure($job)))();
        APP]))->toBe(['laravel-serializable-closure://function():4']);
});

it('shows the Blade file and line of @ds', function () {
    expect(laravelCallersIn([
        'index.php' => <<<'APP'
            <?php

            view()->file(getcwd().'/resources/views/order.blade.php', ['order' => 42])->render();
            APP,
        'resources/views/order.blade.php' => <<<'APP'
            <h1>Order</h1>

            <p>{{ $order }}</p>
            @ds($order)
            APP,
    ]))->toBe(['resources/views/order.blade.php:4']);
});

it('shows the app line that started a Brain action, not the code of the action', function () {
    app(BrainObserver::class)->enable();

    expect(laravelCallersIn([
        'index.php' => <<<'APP'
            <?php

            require 'app/SendMail.php';

            App\Brain\Actions\CallerSendMail::dispatch();
            APP,
        'app/SendMail.php' => <<<'APP'
            <?php

            namespace App\Brain\Actions;

            use Brain\Actions\Events\Processing;

            class CallerSendMail
            {
                public static function dispatch(): void
                {
                    event(new Processing(self::class, ['to' => 'ada@example.com']));
                }
            }
            APP,
    ]))->toBe(['index.php:5']);
})->after(fn () => app(BrainObserver::class)->disable());

it('shows the app line that made the HTTP call, not a macro of the client', function () {
    app(HttpClientObserver::class)->enable();

    expect(laravelCallersIn([
        'index.php' => <<<'APP'
            <?php

            use Illuminate\Support\Facades\Http;

            require 'app/billing.php';

            Http::callerBilling();
            APP,
        'app/billing.php' => <<<'APP'
            <?php

            use GuzzleHttp\Psr7\Request as PsrRequest;
            use Illuminate\Http\Client\Events\RequestSending;
            use Illuminate\Http\Client\Request;
            use Illuminate\Support\Facades\Http;

            Http::macro('callerBilling', function (): void {
                event(new RequestSending(new Request(new PsrRequest('GET', 'https://example.test/invoices'))));
            });
            APP,
    ]))->toBe(['index.php:7']);
})->after(function () {
    app(HttpClientObserver::class)->disable();
    Factory::flushMacros();
});

it('shows the app line of Http::get(), on the request and on the response', function () {
    Http::fake(['example.test/*' => Http::response(['ok' => true])]);
    app(HttpClientObserver::class)->enable();

    expect(laravelCallersIn(['index.php' => <<<'APP'
        <?php

        use Illuminate\Support\Facades\Http;

        Http::get('https://example.test/orders');
        APP]))->toBe(['index.php:5', 'index.php:5']);
})->after(fn () => app(HttpClientObserver::class)->disable());
