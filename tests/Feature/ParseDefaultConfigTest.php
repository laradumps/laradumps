<?php

use Symfony\Component\Yaml\Yaml;

it('parses the config yaml base file: every observer with settings carries them', function () {
    $config = Yaml::parseFile('src/Commands/laradumps-base.yaml');

    $observers = $config['app']['observers'];

    expect(array_keys($config))->toBe(['app', 'extra', 'lens'])
        ->and(array_keys($config['app']))->toBe(['observers'])
        ->and($observers['dump'])->toBeFalse()
        ->and($observers['jobs'])->toBeFalse()
        ->and($observers['mail'])->toBeFalse()
        ->and($observers['queries'])->toBeFalse()
        ->and($observers['brain'])->toBeTrue()
        ->and($observers['http'])->toBeFalse()
        ->and($observers)->not->toHaveKey('slow_queries')
        ->and($observers['logs'])->toMatchArray(['enabled' => true, 'info' => true, 'boost_info' => false])
        ->and($observers['profiler'])->toMatchArray(['enabled' => false, 'auto_middleware' => false, 'max_entries' => 300])
        ->and($observers['profiler']['capture'])->toHaveKey('method')
        ->and($config['lens'])->toBe([
            'enabled' => true,
            'hosts' => [],
            'slow_query_ms' => 100,
            'max_entries' => 50,
            'max_total_entries' => 300,
            'store_mb' => 10,
            'dev_tab' => true,
            'observers' => [
                'queries' => true,
                'gate' => false,
                'cache' => false,
                'commands' => false,
                'scheduled_commands' => false,
                'livewire' => true,
                'inertia' => true,
                'eloquent' => false,
                'events' => false,
                'views' => false,
                'notifications' => false,
                'request' => false,
                'history' => false,
                'profiler' => false,
            ],
        ]);
});
