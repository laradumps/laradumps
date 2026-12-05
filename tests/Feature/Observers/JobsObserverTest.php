<?php

use Illuminate\Queue\Events\JobQueued;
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
