<?php

use LaraDumps\LaraDumps\LaraDumpsServiceProvider;

function exportCachedEnv(): void
{
    $provider = new LaraDumpsServiceProvider(app());
    (fn () => $this->exportCachedEnv())->call($provider);
}

beforeEach(function () {
    app()->instance('config_loaded_from_cache', true);
    putenv('LARADUMPS_DISPATCHER');
    putenv('LARADUMPS_LENS');
    unset($_ENV['LARADUMPS_DISPATCHER'], $_ENV['LARADUMPS_LENS']);
});

afterEach(function () {
    unset($_ENV['LARADUMPS_DISPATCHER'], $_ENV['LARADUMPS_LENS']);
    putenv('LARADUMPS_DISPATCHER');
    putenv('LARADUMPS_LENS');
});

it('puts the cached LARADUMPS_ values back into the env when config is cached', function () {
    config(['laradumps.env' => [
        'LARADUMPS_DISPATCHER' => 'curl',
        'LARADUMPS_LENS' => true,
        'APP_KEY' => 'nope',
    ]]);

    exportCachedEnv();

    expect(getenv('LARADUMPS_DISPATCHER'))->toBe('curl')
        ->and($_ENV['LARADUMPS_DISPATCHER'])->toBe('curl')
        ->and(getenv('LARADUMPS_LENS'))->toBe('true')
        ->and(getenv('APP_KEY'))->not->toBe('nope');
});

it('keeps a real env var and does nothing without a config cache', function () {
    config(['laradumps.env' => ['LARADUMPS_DISPATCHER' => 'cached']]);

    putenv('LARADUMPS_DISPATCHER=real');
    exportCachedEnv();
    expect(getenv('LARADUMPS_DISPATCHER'))->toBe('real');

    putenv('LARADUMPS_DISPATCHER');
    app()->instance('config_loaded_from_cache', false);
    exportCachedEnv();
    expect(getenv('LARADUMPS_DISPATCHER'))->toBeFalse();
});
