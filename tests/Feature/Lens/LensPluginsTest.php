<?php

use Illuminate\Events\Dispatcher;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{Artisan, Event};
use LaraDumps\LaraDumps\Commands\LensInstallCommand;
use LaraDumps\LaraDumps\LaraDumpsServiceProvider;
use LaraDumps\LaraDumps\Lens\{Lens, LensMiddleware, LensPlugin, LensPluginCatalog, LensPlugins, LensVersionedPlugin};
use LaraDumps\LaraDumps\Lens\Plugins\{BrainPlugin, InertiaPlugin, LivewirePlugin};
use LaraDumps\LaraDumps\Observers\BrainObserver;
use LaraDumps\LaraDumpsCore\Actions\Config;
use Orchestra\Testbench\Foundation\Application;
use Symfony\Component\HttpFoundation\Response;

afterEach(function () {
    LensPlugins::detectUsing(null);
    LensInstallCommand::catalogUsing(null);
    LensInstallCommand::composerUsing(null);
    Lens::end();
});

it('registers official Brain and Livewire plugins through Lens::plugin', function () {
    $plugins = Lens::plugins();

    expect($plugins)->toHaveKeys(['brain', 'livewire', 'inertia'])
        ->and($plugins['inertia'])->toBeInstanceOf(InertiaPlugin::class)
        ->and($plugins['inertia']->detects())->toBe(['inertiajs/inertia-laravel'])
        ->and($plugins['brain'])->toBeInstanceOf(BrainPlugin::class)
        ->and($plugins['livewire'])->toBeInstanceOf(LivewirePlugin::class)
        ->and($plugins['brain']->detects())->toBe(['r2luna/brain'])
        ->and($plugins['livewire']->detects())->toBe(['livewire/livewire']);
});

it('skips registering Brain listener when Brain is absent or disabled', function () {
    $original = Event::getFacadeRoot();
    $dispatcher = new Dispatcher();
    Event::swap($dispatcher);

    $makeTempYaml = function (bool $brain): mixed {
        $dir = sys_get_temp_dir().'/ld_plugin_brain_'.bin2hex(random_bytes(4));
        mkdir($dir);
        $file = $dir.'/laradumps.yaml';
        file_put_contents($file, "version: 4\napp:\n  in_testing: true\n  observers:\n    brain: ".($brain ? 'true' : 'false')."\nlens:\n  enabled: true\n");

        $ref = new ReflectionClass(Config::class);
        $pathProp = $ref->getProperty('configFilePath');
        $cacheProp = $ref->getProperty('cachedContent');
        $origPath = $pathProp->isInitialized() ? $pathProp->getValue() : null;
        $origCache = $cacheProp->getValue();

        try {
            $pathProp->setValue(null, $file);
            $cacheProp->setValue(null, null);

            LensPlugins::boot();
        } finally {
            $pathProp->setValue(null, $origPath);
            $cacheProp->setValue(null, $origCache);
            @unlink($file);
            @rmdir($dir);
        }

        return null;
    };

    try {
        LensPlugins::reset();
        Lens::plugin(new BrainPlugin());

        app()->forgetInstance(BrainObserver::class);
        LensPlugins::detectUsing(fn () => false);
        $makeTempYaml(true);
        expect($dispatcher->hasListeners('Brain\\Actions\\Events\\Processing'))->toBeFalse();

        app()->forgetInstance(BrainObserver::class);
        LensPlugins::detectUsing(fn () => true);
        $makeTempYaml(false);
        expect($dispatcher->hasListeners('Brain\\Actions\\Events\\Processing'))->toBeFalse();

        app()->forgetInstance(BrainObserver::class);
        LensPlugins::detectUsing(fn () => true);
        $makeTempYaml(true);
        expect($dispatcher->hasListeners('Brain\\Actions\\Events\\Processing'))->toBeTrue();
    } finally {
        Event::swap($original);
        app()->forgetInstance(BrainObserver::class);
        LensPlugins::reset();
        Lens::plugin(new BrainPlugin());
        Lens::plugin(new LivewirePlugin());
        Lens::plugin(new InertiaPlugin());
        LensPlugins::boot();
    }
});

it('skips injecting livewire.js when livewire package is absent even if yaml enables it', function () {
    LensPlugins::detectUsing(fn () => false);

    $render = function (string $body): string {
        $page = fn () => new Response('<html><head></head><body>'.$body.'</body></html>', 200, ['Content-Type' => 'text/html']);
        $content = (new LensMiddleware())->handle(Request::create('http://localhost/test', 'GET'), $page)->getContent();
        Lens::end();

        return $content;
    };

    $html = withLensYaml('    livewire: true', fn () => $render('<div wire:snapshot="{}" wire:id="a1"></div>'));

    expect($html)->not->toContain('livewire.js')
        ->and($html)->toContain('loader.js');
});

it('skips incompatible third-party plugins with an API version notice', function () {
    $ran = false;
    $incompatible = new class($ran) implements LensPlugin, LensVersionedPlugin
    {
        public function __construct(private bool &$ran) {}

        public function id(): string
        {
            return 'future-tool';
        }

        public function label(): string
        {
            return 'Future Tool';
        }

        public function register(): void
        {
            $this->ran = true;
        }

        public function detects(): array
        {
            return [];
        }

        public function apiVersion(): string
        {
            return '^2';
        }
    };

    try {
        Lens::plugin($incompatible);
        withLensYaml('    future-tool: true', function () use (&$ran) {
            LensPlugins::boot();
            $states = LensPluginCatalog::state();
            $future = array_values(array_filter($states, fn (array $item) => $item['id'] === 'future-tool'))[0] ?? null;

            expect($ran)->toBeFalse()
                ->and($future)->not->toBeNull()
                ->and($future['compatible'])->toBeFalse()
                ->and($future['active'])->toBeFalse()
                ->and($future['notice'])->toContain('Requires Lens API ^2');
        });
    } finally {
        LensPlugins::reset();
        Lens::plugin(new BrainPlugin());
        Lens::plugin(new LivewirePlugin());
        Lens::plugin(new InertiaPlugin());
        LensPlugins::boot();
    }
});

it('lists plugins as JSON and writes selections via php artisan lens:install', function () {
    $dir = sys_get_temp_dir().'/ld_lens_install_'.bin2hex(random_bytes(4));
    mkdir($dir);
    $file = $dir.'/laradumps.yaml';
    file_put_contents($file, "version: 4\napp:\n  in_testing: true\n  observers:\n    brain: true\nlens:\n  enabled: true\n  observers:\n    livewire: true\n");

    $ref = new ReflectionClass(Config::class);
    $pathProp = $ref->getProperty('configFilePath');
    $cacheProp = $ref->getProperty('cachedContent');
    $origPath = $pathProp->isInitialized() ? $pathProp->getValue() : null;
    $origCache = $cacheProp->getValue();

    try {
        $pathProp->setValue(null, $file);
        $cacheProp->setValue(null, null);

        Artisan::call('lens:install', ['--list' => true, '--json' => true]);
        $decoded = json_decode(Artisan::output(), true);

        expect($decoded['api_version'])->toBe(Lens::API_VERSION)
            ->and(array_column($decoded['plugins'], 'id'))->toEqualCanonicalizing(['brain', 'livewire', 'inertia', 'permissions']);

        Artisan::call('lens:install', ['--plugins' => 'livewire', '--no-interaction' => true]);

        expect(Config::observer('brain'))->toBeFalse()
            ->and(Config::lensObserver('livewire'))->toBeTrue();

        Artisan::call('lens:install', ['--plugins' => 'brain,livewire', '--no-interaction' => true]);

        expect(Config::observer('brain'))->toBeTrue()
            ->and(Config::lensObserver('livewire'))->toBeTrue();
    } finally {
        if ($origPath !== null) {
            $pathProp->setValue(null, $origPath);
        }
        $cacheProp->setValue(null, $origCache);
        @unlink($file);
        @rmdir($dir);
    }
});

it('boots a plugin registered after LaraDumps has booted', function () {
    $booted = new ArrayObject();
    $plugin = new class($booted) implements LensPlugin
    {
        public function __construct(private ArrayObject $booted) {}

        public function id(): string
        {
            return 'late';
        }

        public function label(): string
        {
            return 'Late';
        }

        public function register(): void
        {
            $this->booted->append('late');
        }

        public function detects(): array
        {
            return [];
        }
    };

    withLensYaml('    late: true', function () use ($plugin) {
        LensPlugins::reset();
        Application::create(
            resolvingCallback: fn ($app) => $app->booted(fn () => Lens::plugin($plugin)),
            options: ['extra' => [
                'dont-discover' => ['*'],
                'providers' => [LaraDumpsServiceProvider::class],
            ]],
        );
    });

    expect($booted->getArrayCopy())->toBe(['late']);

    LensPlugins::reset();
    Lens::plugin(new BrainPlugin());
    Lens::plugin(new LivewirePlugin());
    Lens::plugin(new InertiaPlugin());
    LensPlugins::boot();
});

it('reads an official plugin as on when its key is missing and keeps third-party plugins off', function () {
    LensPlugins::detectUsing(fn () => true);

    [$inertia, $livewireOff, $thirdParty] = withLensYaml('    livewire: false', fn () => [
        LensPlugins::isEnabled('inertia'),
        LensPlugins::isEnabled('livewire'),
        LensPlugins::isEnabled('acme'),
    ]);

    expect($inertia)->toBeTrue()
        ->and($livewireOff)->toBeFalse()
        ->and($thirdParty)->toBeFalse();
});
