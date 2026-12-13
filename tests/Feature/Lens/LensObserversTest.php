<?php

use Illuminate\Auth\Access\Events\GateEvaluated;
use Illuminate\Cache\Events\CacheHit;
use Illuminate\Console\Scheduling\{CacheEventMutex, CallbackEvent};
use Illuminate\Contracts\Cache\Factory;
use Illuminate\Database\QueryException;
use Illuminate\Events\CallQueuedListener;
use Illuminate\Http\Request;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Pipeline\Pipeline;
use Illuminate\Queue\{CallQueuedClosure, Queue};
use Illuminate\Queue\Events\{JobProcessed, JobProcessing};
use Illuminate\Queue\Jobs\SyncJob;
use Illuminate\Support\Facades\{DB, Log, Mail};
use Illuminate\Support\Facades\Notification as Notifications;
use LaraDumps\LaraDumps\Lens\{Lens, LensDebugTools, LensJobs, LensStore};
use LaraDumps\LaraDumps\Observers\{DebugToolFrames, JobsObserver, LogObserver, QueryObserver};
use LaraDumps\LaraDumps\Observers\ScheduledCommandObserver;
use LaraDumps\LaraDumps\Tests\Support\Models\Dish;
use LaraDumps\LaraDumps\Tests\TestDatabase;
use LaraDumps\LaraDumpsCore\Actions\Config;

afterEach(function () {
    Lens::end();
    Lens::resetEnabledCache();
    Queue::createPayloadUsing(null);
    LensJobs::reset();
    LensStore::setStorageDir(null);
    putenv('LARADUMPS_LENS');
});

it('records queries for Lens while laradumps.yaml has the observer off', function () {
    app(QueryObserver::class)->disable();
    expect(Config::observer('queries'))->toBeFalse();

    DB::select('select 1');
    expect(Lens::summary()['queries'])->toBe(0);

    Lens::begin('req_lens');
    DB::select('select 2');

    expect(Lens::summary()['queries'])->toBe(1)
        ->and(Lens::summary()['off'])->not->toContain('queries');
});

it('skips queries matching ignore_sql_patterns', function () {
    config(['laradumps.queries.ignore_sql_patterns' => ['select 4*']]);

    Lens::begin('req_lens_ignore');
    DB::select('select 3');
    DB::select('select 42');

    expect(Lens::summary()['queries'])->toBe(1);
});

it('flags which queries Eloquent ran so the N+1 hint only suggests a relation for them', function () {
    TestDatabase::migrate();

    Lens::begin('req_lens_eloquent');
    Dish::query()->where('id', 1)->first();
    DB::table('dishes')->where('id', 1)->first();
    DB::select('select 1');

    $flags = array_map(fn (array $payload) => $payload['body']['query']['eloquent'], Lens::end()['payloads']);

    expect($flags)->toBe([true, false, false]);
});

it('records logs and mail for Lens only, with every log level', function () {
    expect(Config::observer('logs'))->toBeFalse()
        ->and(Config::observer('mail'))->toBeFalse();

    // Unit tests never pass Lens::enabled(), so open the gate the way a local debug request would.
    (new ReflectionProperty(Lens::class, 'enabledCache'))->setValue(null, true);
    app(LogObserver::class)->register();
    Lens::begin('req_lens');

    Log::debug('only Lens sees this');
    Mail::raw('Hi', fn ($m) => $m->to('ana@example.com')->subject('Hello'));

    $types = array_column(Lens::end()['payloads'], 'type');

    expect($types)->toContain('log_application')
        ->and($types)->toContain('mail');
});

it('records a mail notification once', function () {
    (new ReflectionProperty(Lens::class, 'enabledCache'))->setValue(null, true);
    Lens::begin('req_lens_notification_mail');

    Notifications::route('mail', 'ada@example.com')->notifyNow(new class() extends Notification
    {
        /** @return list<string> */
        public function via(object $notifiable): array
        {
            return ['mail'];
        }

        public function toMail(object $notifiable): MailMessage
        {
            return (new MailMessage())->subject('Order shipped')->line('On its way.');
        }
    });

    $mails = array_filter(Lens::end()['payloads'], fn (array $payload): bool => $payload['type'] === 'mail');

    expect($mails)->toHaveCount(1);
});

it('records where a logged exception was thrown and its 5 latest frames', function () {
    (new ReflectionProperty(Lens::class, 'enabledCache'))->setValue(null, true);
    app(LogObserver::class)->register();
    Lens::begin('req_lens');

    $line = __LINE__ + 1;
    Log::error('boom', ['exception' => new RuntimeException('boom')]);

    $log = collect(Lens::end()['payloads'])->firstWhere(
        fn (array $payload): bool => ($payload['type'] ?? null) === 'log_application'
            && ($payload['body']['message'] ?? null) === 'boom',
    );

    expect($log['body']['exception']['class'])->toBe(RuntimeException::class)
        ->and($log['body']['exception']['line'])->toBe($line)
        ->and($log['body']['exception']['file'])->toEndWith('LensObserversTest.php')
        ->and($log['body']['exception']['trace'])->toHaveCount(5);
});

it('points a query at the app frame that ran it, with up to 5 trace frames and no connection object', function () {
    Lens::begin('req_lens');

    $line = __LINE__ + 1;
    DB::select('select ?', [1]);

    $query = Lens::end()['payloads'][0];

    expect($query['src']['file'])->toEndWith('LensObserversTest.php')
        ->and($query['src']['line'])->toBe($line)
        ->and(count($query['body']['trace']))->toBeLessThanOrEqual(5)
        ->and($query['body']['query'])->toMatchArray(['sql' => 'select 1', 'pattern' => 'select ?', 'bindings' => [1]])
        ->and($query['body']['query'])->not->toHaveKey('connection');
});

it('labels a query livewire, inertia or xhr, and leaves a page load blank', function () {
    $kind = function (?array $headers) {
        $request = Request::create('/dashboard', 'GET');
        foreach ($headers ?? [] as $name => $value) {
            $request->headers->set($name, $value);
        }
        app()->instance('request', $request);

        Lens::begin('req_lens');
        DB::select('select 1');

        return Lens::end()['payloads'][0]['body']['kind'];
    };

    expect($kind(null))->toBeNull()
        ->and($kind(['X-Requested-With' => 'XMLHttpRequest']))->toBe('xhr')
        ->and($kind(['X-Livewire' => 'true', 'X-Requested-With' => 'XMLHttpRequest']))->toBe('livewire')
        ->and($kind(['X-Inertia' => 'true', 'X-Requested-With' => 'XMLHttpRequest']))->toBe('inertia');
});

it('records transactions as labeled rows that the query count skips', function () {
    Lens::begin('req_lens');

    DB::transaction(fn () => DB::select('select 1'));

    expect(Lens::summary()['queries'])->toBe(1);

    $transactions = collect(Lens::end()['payloads'])->pluck('body.transaction')->filter()->values();

    expect($transactions->all())->toBe(['begin', 'commit']);
});

it('records a failed query with its error', function () {
    Lens::begin('req_lens');

    try {
        DB::select('select * from missing_table');
    } catch (QueryException $exception) {
        app(QueryObserver::class)->handleFailed($exception);
    }

    $query = Lens::end()['payloads'][0];

    expect($query['body']['failed'])->toBeTrue()
        ->and($query['body']['error'])->toContain('missing_table')
        ->and($query['ui'])->toMatchArray(['label' => 'failed', 'color' => 'red']);
});

it('drops queries Debugbar runs from its collectors, not ones passing through its middleware', function () {
    $frame = fn (string $path) => ['file' => base_path($path), 'line' => 10];
    $observer = app(QueryObserver::class);

    expect($observer->resolveSource([$frame('vendor/barryvdh/laravel-debugbar/src/DataCollector/PennantCollector.php'), $frame('public/index.php')]))->toBeNull()
        ->and($observer->resolveSource([$frame('app/Models/Post.php'), $frame('vendor/barryvdh/laravel-debugbar/src/Middleware/InjectDebugbar.php')]))->not->toBeNull();
});

it('skips middleware that only call next and never points at public/index.php', function () {
    $observer = app(QueryObserver::class);
    $package = base_path('vendor/acme/flags/src/Driver.php');

    [$source] = $observer->resolveSource([
        ['file' => $package, 'line' => 12],
        ['file' => base_path('app/Http/Middleware/Guest.php'), 'line' => 19, 'class' => Pipeline::class, 'function' => '{closure:Illuminate\Pipeline\Pipeline::carry():184}'],
        ['file' => base_path('public/index.php'), 'line' => 20],
    ]);

    expect($source)->toBe(['file' => $package, 'line' => 12]);
});

it('tags a job queued while Lens records and keeps what the worker ran for it', function () {
    $dir = sys_get_temp_dir().'/laradumps_lens_jobs_'.bin2hex(random_bytes(6));
    LensStore::setStorageDir($dir);
    app()->detectEnvironment(fn () => 'local');
    config(['app.debug' => true]);
    putenv('LARADUMPS_LENS=true');
    LensJobs::register();

    $queue = app('queue')->connection('sync');
    $createPayload = fn () => $this->createPayload(CallQueuedClosure::create(static fn () => null), 'default');

    Lens::begin('0123456789abcdef', muted: ['mail']);
    $payload = $createPayload->call($queue);
    Lens::end();

    $job = new SyncJob(app(), $payload, 'redis', 'default');
    LensJobs::track(new JobProcessing('redis', $job));
    DB::select('select 1');
    LensJobs::track(new JobProcessed('redis', $job));

    $lines = LensStore::jobUpdates(['0123456789abcdef'])['0123456789abcdef'];
    $record = $lines[1]['record'];

    expect(json_decode($payload, true)[LensJobs::PAYLOAD_KEY])->toBe(['request' => '0123456789abcdef', 'muted' => ['mail']])
        ->and(json_decode($createPayload->call($queue), true))->not->toHaveKey(LensJobs::PAYLOAD_KEY)
        ->and(array_column($lines, 'status'))->toBe(['Processing', 'Processed'])
        ->and($lines[0]['record_id'])->toBe($record['id'])
        ->and($record)->toMatchArray(['kind' => 'job', 'method' => 'JOB', 'parent' => '0123456789abcdef', 'status' => 200])
        ->and(array_column($record['payloads'], 'type'))->toBe(['queries'])
        ->and(Lens::recording())->toBeFalse()
        ->and(LensStore::jobRecords('00000000000000000000000000000000'))->toBe([]);

    array_map('unlink', glob($dir.'/*') ?: []);
    @rmdir($dir);
});

it('keeps a job\'s own status out of the record the worker opens for it', function () {
    $dir = sys_get_temp_dir().'/laradumps_lens_jobs_'.bin2hex(random_bytes(6));
    LensStore::setStorageDir($dir);
    app()->detectEnvironment(fn () => 'local');
    config(['app.debug' => true]);
    putenv('LARADUMPS_LENS=true');
    LensJobs::register();
    app(JobsObserver::class)->enable();

    $queue = app('queue')->connection('sync');
    Lens::begin('0123456789abcdef');
    $payload = (fn () => $this->createPayload(new CallQueuedListener('Listener', 'handle', []), 'default'))->call($queue);
    Lens::end();

    $job = new SyncJob(app(), $payload, 'redis', 'default');
    event(new JobProcessing('redis', $job));
    DB::select('select 1');
    event(new JobProcessed('redis', $job));

    $lines = LensStore::jobUpdates(['0123456789abcdef'])['0123456789abcdef'];

    expect(array_column($lines, 'status'))->toBe(['Processing', 'Processed'])
        ->and(array_column($lines[1]['record']['payloads'], 'type'))->toBe(['queries']);

    app(JobsObserver::class)->disable();
    array_map('unlink', glob($dir.'/*') ?: []);
    @rmdir($dir);
});

it('counts queries past the cap without building their payloads', function () {
    app(QueryObserver::class)->disable();
    Lens::begin('req_cap');

    for ($i = 0; $i < Lens::MAX_PAYLOADS + 7; $i++) {
        DB::select('select ?', [$i]);
    }

    $summary = Lens::summary();
    expect($summary['queries'])->toBe(Lens::MAX_PAYLOADS)
        ->and($summary['overflow'])->toBe(['queries' => 7])
        ->and($summary['overflow_query_ms'])->toBeGreaterThanOrEqual(0.0)
        ->and(array_map(fn ($shape) => [$shape['sql'], $shape['count']], $summary['overflow_shapes']))->toBe([['select ?', 7]]);
});

it('records gate and cache in Lens only when enabled under lens.observers in yaml', function () {
    $dir = sys_get_temp_dir().'/ld_lens_obs_'.bin2hex(random_bytes(4));
    mkdir($dir);
    $file = $dir.'/laradumps.yaml';

    $ref = new ReflectionClass(Config::class);
    $pathProp = $ref->getProperty('configFilePath');
    $cacheProp = $ref->getProperty('cachedContent');
    $origPath = $pathProp->isInitialized() ? $pathProp->getValue() : null;
    $origCache = $cacheProp->getValue();

    try {
        file_put_contents($file, "version: 3\napp:\n  in_testing: true\nlens:\n  enabled: true\n  observers:\n    gate: false\n    cache: false\n");
        $pathProp->setValue(null, $file);
        $cacheProp->setValue(null, null);

        Lens::begin('req_lens_off');
        event(new GateEvaluated(null, 'edit-post', true, []));
        event(new CacheHit('array', 'users:1', 'alice'));
        expect(Lens::end()['payloads'])->toBe([]);

        file_put_contents($file, "version: 3\napp:\n  in_testing: true\nlens:\n  enabled: true\n  observers:\n    gate: true\n    cache: true\n");
        $cacheProp->setValue(null, null);

        Lens::begin('req_lens_on');
        event(new GateEvaluated(null, 'edit-post', true, []));
        event(new CacheHit('array', 'users:1', 'alice'));
        $record = Lens::end();

        expect($record['payloads'][1]['body']['value'])->toBe('alice');

        Lens::begin('req_lens_object');
        event(new CacheHit('array', 'users:2', (object) ['name' => 'bob']));
        expect(Lens::end()['payloads'][0]['body']['value'])->toBeArray()->toHaveKey('ld');

        expect(array_column($record['payloads'], 'type'))->toBe(['gate', 'cache'])
            ->and($record['summary']['dumps'])->toBe(0);
    } finally {
        if ($origPath !== null) {
            $pathProp->setValue(null, $origPath);
        }
        $cacheProp->setValue(null, $origCache);
        @unlink($file);
        @rmdir($dir);
    }
});

it('records a scheduled closure as its own backend record with what ran inside it', function () {
    $event = new CallbackEvent(new CacheEventMutex(app(Factory::class)), fn () => null);
    $event->description = 'prune carts';
    $observer = new ScheduledCommandObserver();

    $observer->open($event);
    Lens::record(['type' => 'cache', 'id' => 'c1', 'body' => ['op' => 'hit', 'key' => 'carts']]);
    $observer->close($event);

    $record = collect(LensStore::backend())->last();

    expect(Lens::recording())->toBeFalse()
        ->and($record)->toMatchArray(['kind' => 'schedule', 'method' => 'SCHEDULE', 'path' => 'prune carts', 'route' => 'Closure', 'status' => 200])
        ->and(array_column($record['payloads'], 'type'))->toBe(['cache', 'schedule'])
        ->and($record['summary']['counts'])->toMatchArray(['cache' => 1, 'artisan' => 1]);
});

it('drops queries Telescope, Pulse and Clockwork run and counts them per tool', function () {
    $frame = fn (string $path) => ['file' => base_path($path), 'line' => 10];
    $observer = app(QueryObserver::class);
    $telescope = [$frame('vendor/laravel/telescope/src/Storage/DatabaseEntriesRepository.php'), $frame('public/index.php')];

    expect($observer->resolveSource($telescope))->toBeNull()
        ->and($observer->resolveSource([$frame('vendor/laravel/pulse/src/Storage/DatabaseStorage.php')]))->toBeNull()
        ->and($observer->resolveSource([$frame('app/Models/Post.php'), $frame('vendor/itsgoingd/clockwork/Clockwork/Support/Laravel/ClockworkMiddleware.php')]))->not->toBeNull()
        ->and(DebugToolFrames::first($telescope))->toBe('Telescope')
        ->and(DebugToolFrames::first([$frame('app/Models/Post.php')]))->toBeNull();

    LensDebugTools::reset();
    LensDebugTools::query('Telescope', 1.5);
    LensDebugTools::query('Telescope', 2.25);

    expect(collect(LensDebugTools::active())->firstWhere('name', 'Telescope'))->toBe(['id' => 'telescope', 'name' => 'Telescope', 'queries' => 2, 'ms' => 3.75, 'off' => false]);
});

it('switches debug tools off from the Lens cookie and reports them as off', function () {
    LensDebugTools::reset();
    LensDebugTools::switchOff('telescope,nope,clockwork');

    expect(config('clockwork.enable'))->toBeFalse()
        ->and(collect(LensDebugTools::active())->where('off', true)->pluck('id')->all())->toBe(['telescope', 'clockwork']);

    LensDebugTools::reset();
});

it('skips queries for Lens when lens.observers.queries is off, and records them when on', function () {
    $count = function (string $flag): int {
        return withLensYaml("    queries: {$flag}", function (): int {
            Lens::begin('req_lens_queries');
            DB::select('select 1');

            return count(Lens::end()['payloads'] ?? []);
        });
    };

    expect($count('false'))->toBe(0)
        ->and($count('true'))->toBe(1);
});
