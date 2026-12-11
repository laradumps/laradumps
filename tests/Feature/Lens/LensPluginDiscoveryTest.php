<?php

use LaraDumps\LaraDumps\Lens\{Lens, LensPluginDiscovery, LensPlugins};
use LaraDumps\LaraDumps\Lens\Plugins\{BrainPlugin, LivewirePlugin, PermissionsPlugin};
use LaraDumps\LaraDumps\Tests\Fixtures\Lens\{DiscoveredAdapter, DiscoveredPlugin};

beforeEach(function () {
    $this->dir = sys_get_temp_dir().'/ld_discovery_'.bin2hex(random_bytes(4));
    mkdir($this->dir);
    $this->installed = $this->dir.'/installed.json';
    $this->cache = $this->dir.'/laradumps-lens.php';
});

afterEach(function () {
    Lens::end();
    Lens::resetAdapters();
    LensPlugins::reset();
    foreach ([new BrainPlugin(), new LivewirePlugin(), new PermissionsPlugin()] as $plugin) {
        Lens::plugin($plugin);
    }
    array_map('unlink', glob($this->dir.'/*') ?: []);
    @rmdir($this->dir);
});

function writeInstalled(string $file, array $lens): void
{
    file_put_contents($file, json_encode(['packages' => [
        ['name' => 'acme/lens-billing', 'extra' => ['laradumps' => ['lens' => $lens]]],
        ['name' => 'acme/other', 'extra' => ['laravel' => ['providers' => []]]],
    ]]));
}

it('registers plugins and adapters declared in extra.laradumps.lens', function () {
    writeInstalled($this->installed, [DiscoveredPlugin::class, DiscoveredAdapter::class, 'Acme\\Missing\\Plugin']);

    LensPluginDiscovery::register($this->installed, $this->cache);

    expect(Lens::plugins())->toHaveKey('discovered')
        ->and(Lens::plugins()['discovered'])->toBeInstanceOf(DiscoveredPlugin::class);

    Lens::begin('req_discovered');
    $ids = array_map(fn (array $payload) => $payload['body']['id'], Lens::end()['payloads']);
    expect($ids)->toContain('discovered-screen');
});

it('caches the declared classes until installed.json changes', function () {
    writeInstalled($this->installed, [DiscoveredPlugin::class]);

    expect(LensPluginDiscovery::classes($this->installed, $this->cache))->toBe([DiscoveredPlugin::class])
        ->and(require $this->cache)->toBe([DiscoveredPlugin::class]);

    file_put_contents($this->cache, '<?php return ["From\\\\Cache"];');
    touch($this->cache, filemtime($this->installed) + 5);
    expect(LensPluginDiscovery::classes($this->installed, $this->cache))->toBe(['From\\Cache']);

    writeInstalled($this->installed, [DiscoveredAdapter::class]);
    touch($this->installed, filemtime($this->cache) + 5);
    expect(LensPluginDiscovery::classes($this->installed, $this->cache))->toBe([DiscoveredAdapter::class]);
});

it('does nothing without installed.json', function () {
    expect(LensPluginDiscovery::classes($this->dir.'/missing.json', $this->cache))->toBe([])
        ->and(is_file($this->cache))->toBeFalse();
});
