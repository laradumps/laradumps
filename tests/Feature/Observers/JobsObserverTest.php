<?php

use Illuminate\Contracts\Encryption\Encrypter;
use Illuminate\Contracts\Queue\{ShouldBeEncrypted, ShouldQueue};
use Illuminate\Queue\Events\{JobProcessed, JobQueued};
use Illuminate\Queue\Jobs\SyncJob;
use LaraDumps\LaraDumps\Observers\JobsObserver;
use Laravel\Horizon\Horizon;

function horizonUrlFor(string $connection): ?string
{
    $observer = new JobsObserver();
    $event = new JobQueued($connection, 'default', 'id-1', fn () => null, '{}', null);

    return (new ReflectionMethod($observer, 'horizonUrl'))->invoke($observer, $event);
}

it('links jobs to Horizon only when Horizon is installed and the connection is redis', function () {
    config(['queue.connections.redis.driver' => 'redis', 'queue.connections.database.driver' => 'database', 'app.url' => 'http://shop.test']);

    expect(horizonUrlFor('redis'))->toBeNull();

    if (! class_exists(Horizon::class)) {
        eval('namespace Laravel\Horizon; class Horizon {}');
    }

    config(['horizon.path' => '/ops/horizon/', 'horizon.domain' => null]);
    expect(horizonUrlFor('redis'))->toBe(url('ops/horizon'))
        ->and(horizonUrlFor('database'))->toBeNull();

    config(['horizon.domain' => 'queues.shop.test']);
    expect(horizonUrlFor('redis'))->toBe('http://queues.shop.test/ops/horizon');
});

class EncryptedJobStub implements ShouldBeEncrypted, ShouldQueue
{
    public string $card = 'hunter2';
}

class VanishedModelJobStub implements ShouldQueue
{
    public int $order = 7;

    public function __wakeup(): void
    {
        throw new RuntimeException('No query results for model [Order] 7');
    }
}

function observedJob(string $command): mixed
{
    $body = json_encode(['uuid' => 'u-1', 'displayName' => 'ShipOrder', 'data' => ['commandName' => 'ShipOrder', 'command' => $command]]);
    $event = new JobProcessed('sync', new SyncJob(app(), $body, 'sync', 'default'));
    $observer = new JobsObserver();

    return (new ReflectionMethod($observer, 'extractJob'))->invoke($observer, $event);
}

it('reads the job when its command can be read', function () {
    expect(observedJob(serialize(new ArrayObject(['order' => 7]))))->toBeInstanceOf(ArrayObject::class);
});

it('never throws into the worker when the command cannot be read', function (Closure $command) {
    $job = observedJob($command());

    expect($job)->toBe(['uuid' => 'u-1', 'displayName' => 'ShipOrder', 'data' => ['commandName' => 'ShipOrder']]);
})->with([
    'encrypted job' => [fn () => app(Encrypter::class)->encrypt(serialize(new EncryptedJobStub()))],
    'model already deleted' => [fn () => serialize(new VanishedModelJobStub())],
    'broken command' => [fn () => 'O:3:"Foo'],
]);
