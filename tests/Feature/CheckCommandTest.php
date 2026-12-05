<?php

use LaraDumps\LaraDumpsCore\Actions\Config;

it('reports the app connection and Lens state, and exits 1 when the app does not answer', function () {
    $server = stream_socket_server('tcp://127.0.0.1:0');
    $port = (int) substr((string) strrchr((string) stream_socket_get_name($server, false), ':'), 1);
    $dir = sys_get_temp_dir().'/ld_check_'.bin2hex(random_bytes(4));
    mkdir($dir);
    $file = $dir.'/laradumps.yaml';
    file_put_contents($file, "version: 2\napp:\n  host: 127.0.0.1\n  fallback_host: null\n  port: {$port}\nlens:\n  enabled: true\n  observers:\n    cache: true\n    gate: false\n");

    $ref = new ReflectionClass(Config::class);
    $path = $ref->getProperty('configFilePath');
    $cache = $ref->getProperty('cachedContent');
    $old = [$path->isInitialized() ? $path->getValue() : null, $cache->getValue()];
    $path->setValue(null, $file);
    $cache->setValue(null, null);
    Config::sendInTests(true);
    config(['app.debug' => true]);

    try {
        $this->artisan('ds:check')
            ->expectsOutputToContain($file)
            ->expectsOutputToContain("answers at 127.0.0.1:{$port}")
            ->expectsOutputToContain('APP_DEBUG is true, lens.enabled is on')
            ->expectsOutputToContain('cache')
            ->assertExitCode(0);

        fclose($server);

        $this->artisan('ds:check')->expectsOutputToContain('no answer')->assertExitCode(1);
    } finally {
        Config::sendInTests(false);
        $old[0] !== null && $path->setValue(null, $old[0]);
        $cache->setValue(null, $old[1]);
        @unlink($file);
        @rmdir($dir);
    }
});
