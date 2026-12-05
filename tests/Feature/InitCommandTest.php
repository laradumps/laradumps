<?php

use LaraDumps\LaraDumpsCore\Actions\Config;
use Symfony\Component\Yaml\Yaml;

it('defaults project.path to the base path and writes empty lens.hosts, wsl and workdir', function () {
    $dir = realpath(sys_get_temp_dir()).'/ld_init_'.bin2hex(random_bytes(4));
    mkdir($dir);
    $cwd = getcwd();
    $ref = new ReflectionClass(Config::class);
    $path = $ref->getProperty('configFilePath');
    $cache = $ref->getProperty('cachedContent');
    $old = [$path->isInitialized() ? $path->getValue() : null, $cache->getValue()];
    chdir($dir);
    $path->setValue(null, $dir.'/laradumps.yaml');
    $cache->setValue(null, null);

    try {
        $this->artisan('ds:init')->expectsOutputToContain($dir.'/laradumps.yaml')->assertSuccessful();

        $raw = file_get_contents($dir.'/laradumps.yaml');
        $yaml = Yaml::parse($raw);

        expect($yaml['project']['path'])->toBe(rtrim(base_path(), '/').'/')
            ->and($yaml['project']['wsl'])->toBeNull()
            ->and($yaml['lens']['hosts'])->toBe([])
            ->and($raw)->toContain('hosts: []')->not->toContain('{  }');
    } finally {
        chdir($cwd);
        $old[0] !== null && $path->setValue(null, $old[0]);
        $cache->setValue(null, $old[1]);
        array_map('unlink', glob($dir.'/{,.}[!.]*', GLOB_BRACE) ?: []);
        @rmdir($dir);
    }
});
