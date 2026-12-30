<?php

use LaraDumps\LaraDumps\Actions\DefaultConfig;
use LaraDumps\LaraDumpsCore\Actions\Config;
use Symfony\Component\Yaml\Yaml;

function withTempLaradumpsConfig(array $content, callable $fn): void
{
    $dir = sys_get_temp_dir().'/ld_selfheal_'.uniqid();
    mkdir($dir);
    $file = $dir.'/laradumps.yaml';
    file_put_contents($file, Yaml::dump($content, 4, 2));

    $ref = new ReflectionClass(Config::class);
    $path = $ref->getProperty('configFilePath');
    $cache = $ref->getProperty('cachedContent');

    $origPath = $path->isInitialized() ? $path->getValue() : null;
    $origCache = $cache->getValue();

    $path->setValue(null, $file);
    $cache->setValue(null, null);

    try {
        $fn($file);
    } finally {
        if ($origPath !== null) {
            $path->setValue(null, $origPath);
        }
        $cache->setValue(null, $origCache);
        @unlink($file);
        @unlink($file.'.bak');
        @rmdir($dir);
    }
}

it('migrates a v1 config, keeps a backup and backfills missing keys using the real schema', function () {
    $stale = [
        'app' => ['project_path' => '/my/project/'],
        'observers' => ['dump' => true, 'jobs' => true],
    ];

    withTempLaradumpsConfig($stale, function ($file) {
        $changed = Config::sync(DefaultConfig::toArray());

        expect($changed)->toBeTrue();

        $written = Yaml::parseFile($file);

        expect($written['version'])->toBe(4)
            ->and($written)->not->toHaveKey('observers')
            ->and($written)->toHaveKeys(['project', 'ui', 'xdebug', 'lens'])
            ->and($written['ui'])->toHaveKey('color_in_screen')
            ->and($written['app']['observers']['profiler']['capture'])->toHaveKey('eloquent')
            ->and($written['app']['observers'])->not->toHaveKeys(['gate', 'cache', 'commands', 'scheduled_commands', 'livewire'])
            ->and($written['lens']['observers'])->toBe([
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
            ])
            ->and($written['project']['path'])->toBe('/my/project/')
            ->and($written['app']['observers']['dump'])->toBeTrue()
            ->and($written['app']['observers']['jobs'])->toBeTrue()
            ->and(Yaml::parseFile($file.'.bak')['app']['project_path'])->toBe('/my/project/');

    });
});

it('prunes keys that are no longer part of the schema', function () {
    $stale = array_replace_recursive(DefaultConfig::toArray(), [
        'project' => ['path' => '/my/project/'],
        'app' => ['observers' => ['obsolete_observer' => true]],
        'removed_section' => ['foo' => 'bar'],
    ]);

    withTempLaradumpsConfig($stale, function ($file) {
        Config::sync(DefaultConfig::toArray());

        $written = Yaml::parseFile($file);

        expect($written['app']['observers'])->not->toHaveKey('obsolete_observer')
            ->and($written)->not->toHaveKey('removed_section')
            ->and($written['project']['path'])->toBe('/my/project/');
    });
});

it('is a no-op when the file already matches the schema', function () {
    $current = DefaultConfig::toArray();
    $current['project']['path'] = '/my/project/';

    withTempLaradumpsConfig($current, function () {
        expect(Config::sync(DefaultConfig::toArray()))->toBeFalse();
    });
});

it('keeps the Lens settings the package reads when the yaml is synced', function () {
    $current = array_replace_recursive(DefaultConfig::toArray(), [
        'lens' => ['store_mb' => 50, 'dev_tab' => false],
    ]);

    withTempLaradumpsConfig($current, function ($file) {
        Config::sync(DefaultConfig::toArray());

        expect(Yaml::parseFile($file)['lens'])->toMatchArray(['store_mb' => 50, 'dev_tab' => false])
            ->and(Config::pendingSync(DefaultConfig::toArray())['removed'])->toBe([]);
    });
});
