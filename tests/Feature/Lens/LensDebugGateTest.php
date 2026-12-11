<?php

use Illuminate\Console\Events\CommandStarting;
use Illuminate\Http\{Request, Response};
use Illuminate\Support\Facades\Config as LaravelConfig;
use LaraDumps\LaraDumps\LaraDumpsServiceProvider;
use LaraDumps\LaraDumps\Lens\{Lens, LensConsole, LensMiddleware, LensStore, LensTests};
use PHPUnit\Event\Code\{TestDox, TestMethod, ThrowableBuilder};
use PHPUnit\Event\TestData\TestDataCollection;
use PHPUnit\Metadata\MetadataCollection;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\NullOutput;

beforeEach(function () {
    LaravelConfig::set('app.key', 'base64:J25zZWRlc2VjdXJlMTIzNDU2Nzg5MDEyMzQ1Njc4OTA=');
    $this->tempDir = sys_get_temp_dir().'/laradumps_lens_debug_'.bin2hex(random_bytes(6));
    @mkdir($this->tempDir, 0700, true);
    LensStore::setStorageDir($this->tempDir);
    (new LaraDumpsServiceProvider(app()))->registerLensRoutes();
});

afterEach(function () {
    config(['app.debug' => true]);
    Lens::end();
    LensConsole::reset();
    Lens::resetEnabledCache();
    array_map('unlink', glob($this->tempDir.'/*') ?: []);
    @rmdir($this->tempDir);
    LensStore::setStorageDir(null);
});

function lensPageRun(): Response
{
    return (new LensMiddleware())->handle(
        Request::create('http://localhost/orders', 'GET'),
        fn () => new Response('<html><body><h1>Orders</h1></body></html>', 200, ['Content-Type' => 'text/html'])
    );
}

function lensFailedTestRun(): void
{
    LensTests::start(new TestMethod('Tests\\Feature\\OrderTest', 'test_it_ships', '/app/tests/Feature/OrderTest.php', 10, new TestDox('Order', 'It ships', 'It ships'), MetadataCollection::fromArray([]), TestDataCollection::fromArray([])));
    LensTests::outcome(500, ThrowableBuilder::from(new RuntimeException('boom')));
    LensTests::finish();
}

it('does nothing with APP_DEBUG=false: no pill, no routes, no recording', function () {
    config(['app.debug' => false]);
    Lens::resetEnabledCache();

    $response = lensPageRun();
    expect($response->getContent())->toBe('<html><body><h1>Orders</h1></body></html>')
        ->and($response->headers->has('X-LaraDumps-Request'))->toBeFalse()
        ->and($response->headers->getCookies())->toBe([]);

    $this->get('/_laradumps/lens/loader.js')->assertNotFound();
    $this->get('/_laradumps/lens/pages/'.str_repeat('a', 32).'?token=x')->assertNotFound();

    Lens::begin('req_off');
    expect(Lens::recording())->toBeFalse();

    (new ReflectionMethod(LensConsole::class, 'start'))->invoke(null, new CommandStarting('app:sync', new ArrayInput([]), new NullOutput()));
    expect(LensConsole::active())->toBeFalse();

    lensFailedTestRun();
    expect(LensStore::backend())->toBe([])
        ->and(Lens::enabled())->toBeFalse()
        ->and(Lens::enabledForWorker())->toBeFalse()
        ->and(glob($this->tempDir.'/*.jsonl') ?: [])->toBe([]);
});

it('records with APP_DEBUG=true: pill, routes and recording', function () {
    config(['app.debug' => true]);

    $response = lensPageRun();
    expect($response->getContent())->toContain('/_laradumps/lens/loader.js')
        ->and($response->headers->has('X-LaraDumps-Request'))->toBeTrue();
    Lens::end();

    $this->get('/_laradumps/lens/loader.js')->assertOk();

    Lens::begin('req_on');
    expect(Lens::recording())->toBeTrue();
    Lens::end();

    lensFailedTestRun();
    expect(LensStore::backend())->toHaveCount(1);

    (new ReflectionMethod(LensConsole::class, 'start'))->invoke(null, new CommandStarting('app:sync', new ArrayInput([]), new NullOutput()));
    expect(LensConsole::active())->toBeTrue();
});
