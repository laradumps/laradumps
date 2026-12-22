<?php

use GuzzleHttp\Cookie\CookieJar;
use Illuminate\Console\Events\CommandFinished;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use LaraDumps\LaraDumps\Lens\Lens;
use LaraDumps\LaraDumps\Observers\{CommandObserver, QueryRequestContext};
use Symfony\Component\Console\Input\{ArrayInput, InputDefinition, InputOption};
use Symfony\Component\Console\Output\NullOutput;

function recordedHttp(callable $call): string
{
    Lens::begin('0123456789abcdef', microtime(true), hrtime(true));
    $call();

    return (string) json_encode(Lens::end()['payloads'], JSON_UNESCAPED_SLASHES);
}

afterEach(fn () => Lens::discard());

it('never records a credential of an outgoing HTTP call', function (callable $call, array $kept) {
    Http::fake(['*' => Http::response(['ok' => true], 200, ['Set-Cookie' => 'session=hunter2; Path=/'])]);

    $recorded = recordedHttp($call);

    expect($recorded)->toContain('[redacted]')->not->toContain('hunter2');

    foreach ($kept as $text) {
        expect($recorded)->toContain($text);
    }
})->with([
    'query string' => [fn () => Http::get('https://api.test/orders?page=2&access_token=hunter2'), ['page=2']],
    'user in the url' => [fn () => Http::get('https://ana:hunter2@api.test/orders'), ['@api.test/orders']],
    'multipart field' => [fn () => Http::asMultipart()->post('https://api.test/login', ['email' => 'ana@test', 'password' => 'hunter2']), ['ana@test']],
    'json string' => [fn () => Http::post('https://api.test/login', ['email' => 'ana@test', 'password' => 'hunter2']), ['ana@test']],
    'json list' => [fn () => Http::post('https://api.test/login', ['email' => 'ana@test', 'password' => ['hunter2']]), ['ana@test']],
    'form field' => [fn () => Http::asForm()->post('https://api.test/login', ['email' => 'ana', 'password' => 'hunter2']), ['email=ana']],
]);

it('records a JSON body as it was sent when it holds no credential', function () {
    Http::fake();

    expect(recordedHttp(fn () => Http::withBody('{"filters":{},"page":1}', 'application/json')->post('https://api.test/orders')))
        ->toContain('"body":"{\\"filters\\":{},\\"page\\":1}"');
});

it('masks the value of every response cookie and keeps its name', function () {
    Http::fake();

    $recorded = recordedHttp(fn () => Http::withOptions(['cookies' => CookieJar::fromArray(['cart' => 'hunter2'], 'api.test')])->get('https://api.test'));

    expect($recorded)->toContain('cart')->not->toContain('hunter2');
});

it('masks credentials in the command line and uri sent with every query', function () {
    $request = Request::create('/reset?page=2&token=hunter2', server: [
        'argv' => ['artisan', 'user:create', 'ana', '--password=hunter2 with spaces', '--api-key', 'hunter2', '--token', '--force', '--name=Ana'],
        'SCRIPT_NAME' => 'artisan',
    ]);
    app()->instance('request', $request);

    $context = (new QueryRequestContext())->resolve();

    expect($context['argv'])->toBe(['artisan', 'user:create', 'ana', '--password=[redacted]', '--api-key', '[redacted]', '--token', '--force', '--name=Ana'])
        ->and($context['uri'])->toBe('reset?page=2&token=[redacted]')
        ->and($context['origin'])->toBe('console');
});

it('masks credentials in the options of a recorded command', function () {
    $input = new ArrayInput(['--password' => 'hunter2', '--name' => 'Ana'], new InputDefinition([
        new InputOption('password', mode: InputOption::VALUE_REQUIRED),
        new InputOption('name', mode: InputOption::VALUE_REQUIRED),
    ]));

    $recorded = withLensYaml('    commands: true', function () use ($input): string {
        Lens::begin('0123456789abcdef', microtime(true), hrtime(true));
        (new CommandObserver())->handle(new CommandFinished('user:create', $input, new NullOutput(), 0));

        return (string) json_encode(Lens::end()['payloads']);
    });

    expect($recorded)->toContain('Ana')->toContain('[redacted]')->not->toContain('hunter2');
});
