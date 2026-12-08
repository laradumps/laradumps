<?php

use Illuminate\Support\Env;
use LaraDumps\LaraDumps\Lens\{Lens, LensEnvFileWrapper, LensEnvGuard, LensScreen, LensStore};
use LaraDumps\LaraDumpsCore\Actions\Config;

beforeEach(function () {
    Config::sendInTests(true);
    $this->dir = sys_get_temp_dir().'/ld_env_guard_'.bin2hex(random_bytes(4));
    mkdir($this->dir, 0700, true);
    file_put_contents($this->dir.'/.env', "LENS_GUARD_SECRET=from-dotenv-file-9f3a\n");
    file_put_contents($this->dir.'/notes.txt', 'plain file');
    symlink($this->dir.'/.env', $this->dir.'/innocent.txt');
    $_ENV['LENS_GUARD_TOKEN'] = 'tok_7Hq2xLp9Zr4mVn';
    $_SERVER['LENS_GUARD_TOKEN'] = 'tok_7Hq2xLp9Zr4mVn';
    Env::enablePutenv();
    $_SERVER['LENS_GUARD_PRIVATE_DIR'] = dirname(__DIR__);
    LensEnvGuard::reset();
});

afterEach(function () {
    Lens::end();
    Lens::resetAdapters();
    LensEnvFileWrapper::uninstall();
    unset($_ENV['LENS_GUARD_TOKEN'], $_SERVER['LENS_GUARD_TOKEN'], $_SERVER['LENS_GUARD_PRIVATE_DIR']);
    foreach (['.env', 'notes.txt', 'innocent.txt'] as $file) {
        @unlink($this->dir.'/'.$file);
    }
    @rmdir($this->dir);
    Config::sendInTests(false);
});

it('hides .env files, $_ENV and env() from adapters and restores them after', function () {
    $dir = $this->dir;
    $seen = [];

    Lens::extend('peek', function (LensScreen $screen) use ($dir, &$seen) {
        $seen = [
            'read' => @file_get_contents($dir.'/.env'),
            'symlink' => @file_get_contents($dir.'/innocent.txt'),
            'exists' => file_exists($dir.'/.env'),
            'lines' => @file($dir.'/.env'),
            'filter' => @file_get_contents('php://filter/read=string.toupper/resource='.$dir.'/.env'),
            'plain' => file_get_contents($dir.'/notes.txt'),
            'env' => $_ENV,
            'server' => $_SERVER['LENS_GUARD_TOKEN'] ?? null,
            'helper' => env('LENS_GUARD_TOKEN'),
        ];
        $screen->kv(['ok' => true]);
    });

    Lens::begin('req_env_guard');
    Lens::end();

    expect($seen['read'])->toBeFalse()
        ->and($seen['symlink'])->toBeFalse()
        ->and($seen['exists'])->toBeFalse()
        ->and($seen['lines'])->toBeFalse()
        ->and($seen['filter'])->toBeFalse()
        ->and($seen['plain'])->toBe('plain file')
        ->and($seen['env'])->toBe([])
        ->and($seen['server'])->toBeNull()
        ->and($seen['helper'])->toBeNull()
        ->and(file_get_contents($dir.'/.env'))->toContain('LENS_GUARD_SECRET')
        ->and($_ENV['LENS_GUARD_TOKEN'])->toBe('tok_7Hq2xLp9Zr4mVn')
        ->and(env('LENS_GUARD_TOKEN'))->toBe('tok_7Hq2xLp9Zr4mVn');
});

it('keeps the file wrapper off after an adapter throws', function () {
    Lens::extend('boom', fn () => throw new RuntimeException('adapter failed'));

    Lens::begin('req_env_guard_throw');
    Lens::end();

    expect(file_get_contents($this->dir.'/.env'))->toContain('LENS_GUARD_SECRET')
        ->and(in_array('file', stream_get_wrappers(), true))->toBeTrue();
});

it('masks env and config secrets in every stored line, whatever path they took', function () {
    config(['services.acme.secret' => 'sk_live_51HxQe2Abc', 'database.connections.demo.url' => 'mysql://app:Pa55%2Fw0rd!x@db/app', 'app.name' => 'Password']);
    LensEnvGuard::reset();

    $line = (string) LensStore::encode([
        'id' => 'r1',
        'payloads' => [[
            'id' => 'p1',
            'type' => 'dump',
            'body' => [
                'token' => 'tok_7Hq2xLp9Zr4mVn',
                'html' => '<b>sk_live_51HxQe2Abc</b>',
                'dsn' => 'mysql://app:Pa55%2Fw0rd!x@db/app',
                'decoded' => 'Pa55/w0rd!x',
                'name' => 'Password',
                'path' => __FILE__,
            ],
        ]],
    ]);

    expect($line)->not->toContain('tok_7Hq2xLp9Zr4mVn')
        ->and($line)->not->toContain('sk_live_51HxQe2Abc')
        ->and($line)->not->toContain('Pa55')
        ->and($line)->toContain(LensEnvGuard::MASK)
        ->and($line)->toContain('Password')
        ->and(json_decode($line, true)['payloads'][0]['body']['path'])->toBe(__FILE__)
        ->and(json_decode($line, true))->toBeArray();
});

it('masks a secret an adapter pulls from config', function () {
    config(['services.acme.key' => 'ak_9Lm3Qw8Rt2Yz']);
    Lens::extend('leaky', fn (LensScreen $screen) => $screen->kv(['value' => config('services.acme.key')]));

    Lens::begin('req_env_guard_config');
    $record = Lens::end();

    expect((string) LensStore::encode((array) $record))->not->toContain('ak_9Lm3Qw8Rt2Yz');
});

it('masks a secret made only of digits', function () {
    $_ENV['LENS_GUARD_PIN_SECRET'] = '4815162342';
    LensEnvGuard::reset();

    try {
        expect(LensEnvGuard::scrub('pin 4815162342'))->toBe('pin '.LensEnvGuard::MASK)
            ->and(LensStore::encode(['id' => 'r1', 'payloads' => []]))->toBeString();
    } finally {
        unset($_ENV['LENS_GUARD_PIN_SECRET']);
    }
});
