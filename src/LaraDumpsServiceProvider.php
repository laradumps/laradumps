<?php

namespace LaraDumps\LaraDumps;

use Illuminate\Contracts\Http\Kernel;
use Illuminate\Foundation\DevCommands;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Http\Events\RequestHandled;
use Illuminate\Routing\Events\{PreparingResponse, ResponsePrepared, RouteMatched};
use Illuminate\Support\Facades\{App, Blade, Event, Route};
use Illuminate\Support\ServiceProvider;
use LaraDumps\LaraDumps\Actions\DefaultConfig;
use LaraDumps\LaraDumps\Commands\{CheckCommand, InitCommand, LensCompareCommand, LensContextCommand, LensInstallCommand, LensQueriesCommand, LensRequestsCommand, LensWatchCommand};
use LaraDumps\LaraDumps\Lens\{Lens, LensConsole, LensController, LensGuard, LensJobs, LensMiddleware, LensPluginDiscovery, LensPlugins};
use LaraDumps\LaraDumps\Lens\Plugins\{BrainPlugin, InertiaPlugin, LivewirePlugin, PermissionsPlugin};
use LaraDumps\LaraDumps\Middleware\ProfileMiddleware;
use LaraDumps\LaraDumps\Observers\{BrainObserver,
    CacheObserver,
    CommandObserver,
    DumpObserver,
    EventObserver,
    GateObserver,
    HttpClientObserver,
    HydrationObserver,
    JobsObserver,
    LogObserver,
    MailObserver,
    NotificationObserver,
    ProfileObserver,
    QueryObserver,
    RequestObserver,
    RouteInspectorObserver,
    ScheduledCommandObserver,
    ViewObserver};
use LaraDumps\LaraDumps\Profile\ProfileManager;
use LaraDumps\LaraDumps\Support\{JobContext, MacroRegistrar, ModelCaster};
use LaraDumps\LaraDumpsCore\Actions\{Config, WireEncoder};
use LaraDumps\LaraDumpsCore\Dispatcher\{Buffer, Capture};
use LaraDumps\LaraDumpsCore\Payloads\Payload;

class LaraDumpsServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        if (! defined('LARADUMPS_REQUEST_ID')) {
            define('LARADUMPS_REQUEST_ID', uniqid());
        }

        WireEncoder::addCasters([Model::class => ModelCaster::cast(...)]);

        $this->publishes([
            __DIR__.'/../resources/config/laradumps.php' => config_path('laradumps.php'),
        ], 'laradumps-config');

        $this->createDirectives();

        $this->bootObservers();

        $this->bootPlugins();

        $this->bootLens();

        $this->commands([InitCommand::class, CheckCommand::class, LensRequestsCommand::class, LensQueriesCommand::class, LensCompareCommand::class, LensContextCommand::class, LensInstallCommand::class, LensWatchCommand::class]);

        $this->loadViewsFrom(__DIR__.'/../resources/views', 'laradumps');
    }

    public function register(): void
    {
        $this->mergeConfigFrom(
            __DIR__.'/../resources/config/laradumps.php',
            'laradumps'
        );

        $this->exportCachedEnv();

        Config::registerDefaults(DefaultConfig::packageDefaults());

        $this->registerCaptureContext();

        $this->app->booting(function (): void {
            if (Lens::enabled()) {
                $this->hideLensFromDebugTools();
            }
        });

        $file = str_replace('/', DIRECTORY_SEPARATOR, __DIR__.'/functions.php');

        $file = __DIR__.DIRECTORY_SEPARATOR.'functions.php';

        if (file_exists($file)) {
            require_once $file;
        }

        $this->app->singleton(JobsObserver::class);
        $this->app->singleton(CommandObserver::class);
        $this->app->singleton(ScheduledCommandObserver::class);
        $this->app->singleton(CacheObserver::class);
        $this->app->singleton(GateObserver::class);
        $this->app->singleton(QueryObserver::class);
        $this->app->singleton(HttpClientObserver::class);
        $this->app->singleton(DumpObserver::class);
        $this->app->singleton(BrainObserver::class);
        $this->app->singleton(ProfileObserver::class);
        $this->app->singleton(RequestObserver::class);
        $this->app->singleton(HydrationObserver::class);
        $this->app->singleton(EventObserver::class);
        $this->app->singleton(ViewObserver::class);
        $this->app->singleton(NotificationObserver::class);
        $this->app->singleton(RouteInspectorObserver::class);
        $this->app->singleton(ProfileManager::class, fn () => app(ProfileObserver::class)->getManager());

        MacroRegistrar::register();
    }

    private function createDirectives(): void
    {
        Blade::directive('ds', fn (mixed $args): string => '<?php dsBlade('.(is_scalar($args) ? (string) $args : '').'); ?>');
    }

    private function bootObservers(): void
    {
        app(RequestObserver::class)->register();
        app(JobsObserver::class)->register();
        app(CommandObserver::class)->register();
        app(ScheduledCommandObserver::class)->register();
        app(CacheObserver::class)->register();
        app(GateObserver::class)->register();
        app(HttpClientObserver::class)->register();
        app(LogObserver::class)->register();
        app(QueryObserver::class)->register();
        app(MailObserver::class)->register();
        app(DumpObserver::class)->register();
        app(ProfileObserver::class)->register();
        app(HydrationObserver::class)->register();
        app(EventObserver::class)->register();
        app(ViewObserver::class)->register();
        app(NotificationObserver::class)->register();
        app(RouteInspectorObserver::class)->register();

        $this->registerProfileMiddleware();
        $this->bootBuffer();
    }

    private function registerCaptureContext(): void
    {
        Capture::context(static function (Payload $payload): array {
            if ($payload->type() === 'jobs') {
                return [];
            }

            $job = JobContext::current();

            return $job === null ? [] : ['job' => $job];
        });
    }

    private function bootLens(): void
    {
        Capture::addSink(static function (array $payload): void {
            if (! LensJobs::isOwnStatus($payload)) {
                Lens::record($payload);
            }
        }, 'lens');

        Event::listen('Laravel\Octane\Events\RequestReceived', static function (): void {
            Lens::markOctane();
            Lens::discard();
        });

        if (! Lens::enabled() && ! Lens::enabledForWorker()) {
            return;
        }

        LensJobs::register();

        if ($this->app->runningInConsole() && ! $this->app->runningUnitTests()) {
            LensConsole::register();
        }

        $this->registerDevTab();

        if (! Lens::enabled()) {
            return;
        }

        if (! $this->app->runningInConsole() && ! $this->app->runningUnitTests()) {
            $this->app->booted(static fn () => Lens::markBooted());
            $this->app->make(Kernel::class)->pushMiddleware(LensMiddleware::class);
            $this->listenLensPhases();
        }

        $this->registerLensRoutes();
    }

    /**
     * Adds a "lens" tab to php artisan dev (Laravel 13+), running lens:watch in line mode.
     * Only when Lens can record (APP_DEBUG on, lens.enabled not false); lens.dev_tab: false in laradumps.yaml turns it off.
     */
    public function registerDevTab(): void
    {
        if (! class_exists('Illuminate\\Foundation\\DevCommands') || Config::get('lens.dev_tab', true) === false) {
            return;
        }

        DevCommands::artisan('lens:watch', 'lens')->purple();
    }

    private function bootPlugins(): void
    {
        Lens::plugin(new BrainPlugin());
        Lens::plugin(new LivewirePlugin());
        Lens::plugin(new InertiaPlugin());
        Lens::plugin(new PermissionsPlugin());
        LensPluginDiscovery::register();
        $this->app->booted(static fn () => LensPlugins::boot());
    }

    private function listenLensPhases(): void
    {
        $events = [
            RouteMatched::class => 'routed',
            PreparingResponse::class => 'preparing',
            ResponsePrepared::class => 'prepared',
            RequestHandled::class => 'handled',
        ];

        foreach ($events as $event => $phase) {
            if (class_exists($event)) {
                Event::listen($event, static fn () => Lens::mark($phase));
            }
        }
    }

    public function hideLensFromDebugTools(): void
    {
        foreach (['debugbar.except', 'telescope.ignore_paths'] as $key) {
            $paths = config($key);

            if (is_array($paths) && ! in_array('_laradumps*', $paths, true)) {
                config([$key => [...$paths, '_laradumps*']]);
            }
        }
    }

    public function registerLensRoutes(): void
    {
        Route::any('/_laradumps/lens/{path}', [LensController::class, 'handle'])
            ->where('path', '.*')
            ->middleware(LensGuard::class);
    }

    /**
     * With `config:cache` Laravel skips .env, so the LARADUMPS_* values the config captured go back into the env.
     * A real env var still wins.
     */
    private function exportCachedEnv(): void
    {
        if (! App::configurationIsCached()) {
            return;
        }

        foreach ((array) config('laradumps.env', []) as $name => $value) {
            $this->restoreEnvEntry($name, $value);
        }
    }

    private function restoreEnvEntry(mixed $name, mixed $value): void
    {
        if (! is_string($name) || ! str_starts_with($name, 'LARADUMPS_') || ! is_scalar($value) || $value === '') {
            return;
        }

        if (getenv($name) !== false && getenv($name) !== '') {
            return;
        }

        $formatted = is_bool($value) ? ($value ? 'true' : 'false') : (string) $value;
        putenv($name.'='.$formatted);
        $_ENV[$name] = $formatted;
    }

    private function bootBuffer(): void
    {
        $buffer = Buffer::class;

        if (class_exists($buffer)) {
            $buffer::listen($this->app);
        }
    }

    private function registerProfileMiddleware(): void
    {
        if (! Config::observer('profiler')) {
            return;
        }

        if (! boolval(Config::get('app.observers.profiler.auto_middleware', false))) {
            return;
        }

        if ($this->app->runningInConsole()) {
            return;
        }

        $kernel = $this->app->make(Kernel::class);
        $kernel->pushMiddleware(ProfileMiddleware::class);
    }
}
