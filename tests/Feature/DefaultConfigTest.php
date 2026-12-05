<?php

use LaraDumps\LaraDumps\Actions\DefaultConfig;

it('merges the core and package base templates into the full schema', function () {
    $schema = DefaultConfig::toArray();

    expect($schema)->toHaveKeys(['version', 'app', 'project', 'ui', 'xdebug', 'extra', 'lens'])
        ->and($schema)->not->toHaveKey('observers')
        ->and($schema['ui'])->toHaveKeys(['color_in_screen', 'raise_app', 'code_snippet'])
        ->and($schema['app'])->toHaveKeys(['host', 'port', 'in_testing', 'observers'])
        ->and($schema['app']['observers'])->toHaveKeys(['dump', 'original_dump', 'jobs', 'mail', 'queries', 'brain', 'http', 'logs', 'profiler'])
        ->and($schema['app']['observers'])->not->toHaveKey('slow_queries')
        ->and($schema['app']['observers']['profiler']['capture'])->toHaveKey('eloquent');
});
