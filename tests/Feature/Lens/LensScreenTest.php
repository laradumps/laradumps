<?php

use Illuminate\Broadcasting\Channel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Notifications\Events\NotificationSent;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\{Event, Http, Schema, View};
use LaraDumps\LaraDumps\Lens\{Lens, LensScreen, LensScreenAdapter};
use LaraDumps\LaraDumps\Observers\{EventObserver, HydrationObserver, NotificationObserver, RouteInspectorObserver, ViewObserver};
use LaraDumps\LaraDumpsCore\Actions\Config;

class OrderShippedStub implements ShouldBroadcast
{
    /** @return array<Channel> */
    public function broadcastOn(): array
    {
        return [new Channel('orders')];
    }
}

beforeEach(function () {
    Config::sendInTests(true);
});

afterEach(function () {
    Lens::end();
    Lens::resetAdapters();
    Config::set('lens.observers.eloquent', false);
    Config::set('lens.observers.events', false);
    Config::set('lens.observers.views', false);
    Config::set('lens.observers.notifications', false);
    Config::set('lens.observers.request', false);
    Config::sendInTests(false);
});

it('builds dynamic screens with kv, table, timeline and dump blocks', function () {
    Lens::begin('req_screen');

    Lens::screen('billing', 'Billing', 'credit-card')
        ->kv(['Customer' => 'ana@acme.test', 'Plan' => 'Team'], 'Account')
        ->row(['invoice.paid', '$49.00'], detail: ['invoice' => 'in_1'], badge: 'success', duration: 12.4, columns: ['Event', 'Amount'])
        ->timeline('Steps', [['label' => 'Webhook verified', 'badge' => 'info', 'ms' => 1.2]])
        ->dump('Raw', ['ok' => true]);

    $record = Lens::end();
    $payload = $record['payloads'][0];

    expect($payload['type'])->toBe('lens_screen')
        ->and($payload['body']['id'])->toBe('billing')
        ->and($payload['body']['label'])->toBe('Billing')
        ->and($payload['body']['count'])->toBe(5)
        ->and($record['summary']['counts']['screen:billing'])->toBe(5);
});

it('runs registered screen adapters and skips muted or empty screens', function () {
    $adapter = new class() implements LensScreenAdapter
    {
        public function id(): string
        {
            return 'custom';
        }

        public function build(LensScreen $screen): void
        {
            $screen->label('Custom')->kv(['A' => 1]);
        }
    };

    Lens::extend('custom', $adapter);
    Lens::extend('empty', fn (LensScreen $screen) => $screen->label('Empty'));

    Lens::begin('req_adapter');
    $record = Lens::end();
    expect($record['payloads'])->toHaveCount(1)
        ->and($record['payloads'][0]['body']['id'])->toBe('custom');

    Lens::begin('req_muted', muted: ['screen:custom']);
    expect(Lens::end()['payloads'])->toBe([]);
});

it('counts eloquent activity per model class into the models screen', function () {
    Config::set('lens.observers.eloquent', true);
    app(HydrationObserver::class);

    $user = new class() extends Model {};
    Lens::begin('req_hydrate');
    Event::dispatch('eloquent.retrieved:'.$user::class, [$user]);
    Event::dispatch('eloquent.retrieved:'.$user::class, [$user]);
    $record = Lens::end();

    expect($record['payloads'])->toHaveCount(1)
        ->and($record['payloads'][0]['body']['id'])->toBe('models')
        ->and($record['payloads'][0]['body']['blocks'][0]['items'][0]['value'])->toBe(2);
});

it('records non-framework events into the events screen', function () {
    Config::set('lens.observers.events', true);
    app(EventObserver::class);

    Lens::begin('req_events');
    Event::dispatch('order.placed', ['id' => 42]);
    Event::dispatch('eloquent.booted:App\\Models\\User', ['id' => 1]);
    Event::dispatch('Illuminate\\Redis\\Events\\CommandExecuted', ['get']);
    $record = Lens::end();

    expect($record['payloads'])->toHaveCount(1)
        ->and($record['payloads'][0]['body']['id'])->toBe('events')
        ->and($record['payloads'][0]['body']['blocks'][0]['rows'])->toHaveCount(1)
        ->and($record['payloads'][0]['body']['blocks'][0]['rows'][0]['cells'][0])->toBe('order.placed');
});

it('keeps secrets of app and HTTP client events out of the events screen', function () {
    Config::set('lens.observers.events', true);
    app(EventObserver::class);
    Http::fake(['shop.example.com/*' => Http::response(['ok' => true, 'token' => 'response-token-value'], 201)]);

    Lens::begin('req_events_secrets');
    Event::dispatch('customer.registered', [['email' => 'ada@example.com', 'password' => 'app-password-value']]);
    Http::withToken('bearer-token-value')
        ->withHeaders(['X-Api-Key' => 'api-key-value'])
        ->post('https://shop.example.com/charge', ['password' => 'password-value', 'amount' => 10]);
    $json = json_encode(Lens::end()['payloads']);

    expect($json)->toContain('customer.registered')->toContain('RequestSending')->toContain('ada@example.com')->toContain('[redacted]')
        ->not->toContain('app-password-value')
        ->not->toContain('bearer-token-value')
        ->not->toContain('api-key-value')
        ->not->toContain('password-value')
        ->not->toContain('response-token-value');
});

it('records rendered blade views into the views screen', function () {
    Config::set('lens.observers.views', true);
    app(ViewObserver::class);

    Lens::begin('req_views');
    $path = tempnam(sys_get_temp_dir(), 'ldv').'.blade.php';
    file_put_contents($path, 'hello {{ $name }}');
    try {
        View::file($path, ['name' => 'LaraDumps'])->render();
    } finally {
        @unlink($path);
    }
    $record = Lens::end();

    expect($record['payloads'])->toHaveCount(1)
        ->and($record['payloads'][0]['body']['id'])->toBe('views')
        ->and($record['payloads'][0]['body']['blocks'][0]['rows'])->toHaveCount(1);
});

it('records notifications into the notifications screen', function () {
    Config::set('lens.observers.notifications', true);
    app(NotificationObserver::class);

    $notifiable = new class()
    {
        public function getKey(): int
        {
            return 7;
        }
    };
    $notification = new class() extends Notification {};

    Lens::begin('req_notifications');
    Event::dispatch(new NotificationSent($notifiable, $notification, 'database', 'ok'));
    $record = Lens::end();

    expect($record['payloads'])->toHaveCount(1)
        ->and($record['payloads'][0]['body']['id'])->toBe('notifications')
        ->and($record['payloads'][0]['body']['blocks'][0]['rows'][0]['cells'][0])->toBe('Notification');
});

it('records a broadcast that goes to the queue', function () {
    Config::set('lens.observers.notifications', true);
    config(['queue.default' => 'database', 'queue.connections.database.connection' => null]);
    Schema::create('jobs', function (Blueprint $table) {
        $table->id();
        $table->string('queue');
        $table->longText('payload');
        $table->unsignedTinyInteger('attempts');
        $table->unsignedInteger('reserved_at')->nullable();
        $table->unsignedInteger('available_at');
        $table->unsignedInteger('created_at');
    });

    Lens::begin('req_broadcast');
    broadcast(new OrderShippedStub());
    $payloads = Lens::end()['payloads'];
    $screens = array_values(array_filter($payloads, fn (array $payload): bool => ($payload['body']['id'] ?? null) === 'notifications'));

    expect($screens)->toHaveCount(1)
        ->and($screens[0]['body']['blocks'][0]['rows'][0]['cells'])->toBe(['Broadcast', OrderShippedStub::class, 'orders']);
});

it('records route, headers and session into the request screen', function () {
    Config::set('lens.observers.request', true);
    app(RouteInspectorObserver::class);

    Lens::begin('req_route');
    $record = Lens::end();

    expect($record['payloads'])->toHaveCount(1)
        ->and($record['payloads'][0]['body']['id'])->toBe('request')
        ->and($record['payloads'][0]['body']['blocks'][0]['kind'])->toBe('kv');
});

it('adds Headers and Query String blocks to the request screen with secrets redacted', function () {
    Config::set('lens.observers.request', true);
    app()->instance('request', Request::create('/x', 'GET', ['q' => '1', 'token' => 'abc'], [], [], ['HTTP_AUTHORIZATION' => 'Bearer secret', 'HTTP_X_TEST' => 'ok']));

    Lens::begin('req_headers');
    $record = Lens::end();
    $json = json_encode($record['payloads'][0]['body']['blocks']);

    expect($json)->toContain('Headers')->toContain('Query String')->toContain('x-test')
        ->not->toContain('Bearer secret')->not->toContain('abc');
});

it('declares a live block the drawer feeds from a browser event', function () {
    $screen = (new LensScreen('time', 'Time Spent', 'clock'))
        ->live('Trackers', 'tracker-data-update', 'trackers', [
            'url' => 'URL',
            'timeSpentSeconds' => ['label' => 'Time', 'format' => 'duration'],
        ], 'get-tracker-data');

    expect($screen->isEmpty())->toBeFalse()
        ->and($screen->toArray()['blocks'][0])->toBe([
            'kind' => 'live',
            'title' => 'Trackers',
            'event' => 'tracker-data-update',
            'path' => 'trackers',
            'columns' => [
                ['key' => 'url', 'label' => 'URL', 'format' => null],
                ['key' => 'timeSpentSeconds', 'label' => 'Time', 'format' => 'duration'],
            ],
            'request' => 'get-tracker-data',
        ]);
});

it('stores the origin offset of a row only when it is given', function () {
    Lens::begin('req_row_at');

    $screen = Lens::screen('offsets', 'Offsets');
    $screen->row(cells: ['with'], at: 12.345);
    $screen->row(cells: ['without']);

    $rows = $screen->toArray()['blocks'][0]['rows'];

    expect($rows[0]['at'])->toBe(12.35)
        ->and($rows[1])->not->toHaveKey('at');
});
