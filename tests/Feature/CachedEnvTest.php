<?php

use LaraDumps\LaraDumps\LaraDumpsServiceProvider;
use LaraDumps\LaraDumpsCore\Actions\ConfigEnvironment;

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

it('keeps Lens off when .env turns it off and the config is cached', function () {
    $_ENV['LARADUMPS_LENS'] = 'false';

    try {
        config(['laradumps.env' => (require __DIR__.'/../../resources/config/laradumps.php')['env']]);
        unset($_ENV['LARADUMPS_LENS']);
        expect(ConfigEnvironment::envOverride('lens.enabled'))->toBeNull();

        exportCachedEnv();

        expect(ConfigEnvironment::envOverride('lens.enabled'))->toBeFalse();
    } finally {
        unset($_ENV['LARADUMPS_LENS']);
        putenv('LARADUMPS_LENS');
    }
});

it('adds the names a config published by an older version does not list', function () {
    app()->instance('config_loaded_from_cache', false);
    $_ENV['LARADUMPS_LENS'] = 'false';
    config(['laradumps' => ['env' => ['LARADUMPS_DISPATCHER' => 'null', 'MINE' => 1], 'queries' => ['ignore_routes_patterns' => ['admin/*']]]]);

    try {
        (new LaraDumpsServiceProvider(app()))->register();

        expect(config('laradumps.env'))->toMatchArray(['LARADUMPS_LENS' => false, 'LARADUMPS_DISPATCHER' => 'null', 'MINE' => 1])
            ->and(config('laradumps.queries'))->toBe(['ignore_routes_patterns' => ['admin/*']]);
    } finally {
        unset($_ENV['LARADUMPS_LENS']);
    }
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

it('keeps the project path of .env when the config is cached', function () {
    $_ENV['LARADUMPS_PROJECT_PATH'] = '/Users/ana/shop/';

    try {
        config(['laradumps.env' => (require __DIR__.'/../../resources/config/laradumps.php')['env']]);
        unset($_ENV['LARADUMPS_PROJECT_PATH']);

        exportCachedEnv();

        expect(getenv('LARADUMPS_PROJECT_PATH'))->toBe('/Users/ana/shop/');
    } finally {
        unset($_ENV['LARADUMPS_PROJECT_PATH']);
        putenv('LARADUMPS_PROJECT_PATH');
    }
});
