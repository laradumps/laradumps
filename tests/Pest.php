<?php

use Dotenv\Dotenv;
use LaraDumps\LaraDumps\Lens\{Lens, LensPlugins};
use LaraDumps\LaraDumps\Tests\TestCase;
use LaraDumps\LaraDumpsCore\Actions\Config;

uses(TestCase::class)->in('Feature');
uses()->afterEach(function () {
    Lens::discard();
    LensPlugins::detectUsing(null);
})->in('Feature');

const LENS_BROWSER = '0123456789abcdef0123456789abcdef';

// Core classes newer than the installed laradumps-core load from a sibling checkout, when there is one.
spl_autoload_register(function (string $class): void {
    $prefix = 'LaraDumps\\LaraDumpsCore\\';
    $file = dirname(__DIR__, 2).'/laradumps-core/src/'.str_replace('\\', '/', substr($class, strlen($prefix))).'.php';

    if (str_starts_with($class, $prefix) && is_file($file)) {
        require_once $file;
    }
}, prepend: true);

function laravel_path($path = ''): string
{
    return str_replace('/', DIRECTORY_SEPARATOR, __DIR__.'/../vendor/orchestra/testbench-core/laravel/'.$path);
}

function fixtureEnv(string $filename, $replace = []): void
{
    $fixturePath = str_replace('/', DIRECTORY_SEPARATOR, __DIR__.'/Fixtures/');

    if (! file_exists($fixturePath.$filename)) {
        throw new Exception(sprintf('The fixture %s does not exist', $fixturePath.$filename));
    }

    $env = Dotenv::parse(file_get_contents($fixturePath.$filename));

    $env = array_merge($env, $replace);

    foreach ($env as $key => $value) {
        putenv("{$key}={$value}");
    }
}

function withLensYaml(string $lensObservers, Closure $test): mixed
{
    $dir = sys_get_temp_dir().'/ld_lens_yaml_'.bin2hex(random_bytes(4));
    mkdir($dir);
    $file = $dir.'/laradumps.yaml';
    file_put_contents($file, "version: 4\napp:\n  in_testing: true\nlens:\n  enabled: true\n  observers:\n{$lensObservers}\n");

    $ref = new ReflectionClass(Config::class);
    $pathProp = $ref->getProperty('configFilePath');
    $cacheProp = $ref->getProperty('cachedContent');
    $origPath = $pathProp->isInitialized() ? $pathProp->getValue() : null;
    $origCache = $cacheProp->getValue();

    try {
        $pathProp->setValue(null, $file);
        $cacheProp->setValue(null, null);

        return $test();
    } finally {
        $pathProp->setValue(null, $origPath);
        $cacheProp->setValue(null, $origCache);
        @unlink($file);
        @rmdir($dir);
    }
}
