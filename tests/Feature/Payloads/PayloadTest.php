<?php

use Illuminate\Log\Events\MessageLogged;
use LaraDumps\LaraDumps\Payloads\{LogPayload, MailablePayload, MarkdownPayload, ModelPayload};
use LaraDumps\LaraDumps\Tests\Support\Classes\TestMail;
use LaraDumps\LaraDumps\Tests\Support\Models\Dish;
use LaraDumps\LaraDumpsCore\Actions\WireEncoder;
use LaraDumps\LaraDumpsCore\Dispatcher\Capture;
use LaraDumps\LaraDumpsCore\LaraDumps;
use LaraDumps\LaraDumpsCore\Payloads\{DumpPayload, TablePayload};
use Ramsey\Uuid\Uuid;

it('should return the correct payload to dump', function () {
    $args = [
        'name' => 'Luan',
    ];

    [$args] = WireEncoder::encode($args);
    $notificationId = Uuid::uuid4()->toString();

    $frame = [
        'file' => 'Test',
        'line' => 1,
    ];

    $laradumps = new LaraDumps(notificationId: $notificationId);
    $payload = new DumpPayload($args);
    $payload->setFrame($frame);

    $payload = $laradumps->send($payload, withFrame: false)->toArray();

    expect($payload)
        ->id->toBeUuid()
        ->type->toBe('dump')
        ->src->toBe(['file' => 'Test', 'line' => 1])
        ->and($payload['body']['dump'])
        ->toBe(['ld' => ['t' => 'a', 'n' => 1, 'k' => [['name', 'Luan']]]]);
});

it('should return the correct payload to model', function () {
    $dish = Dish::query()->first();

    $frame = [
        'file' => 'Test',
        'line' => 1,
    ];

    $laradumps = new LaraDumps();
    $payload = new ModelPayload($dish);
    $payload->setFrame($frame);

    $payload = $laradumps->send($payload, withFrame: false)->toArray();

    expect($payload)
        ->id->toBeUuid()
        ->type->toBe('model')
        ->src->toBe(['file' => 'Test', 'line' => 1])
        ->and($payload['body']['relations'])
        ->toMatchArray([])
        ->and($payload['body']['className'])
        ->toBe('LaraDumps\LaraDumps\Tests\Support\Models\Dish')
        ->and(array_column($payload['body']['attributes'][0]['ld']['k'], 1, 0))
        ->toMatchArray(['id' => 1, 'name' => 'Pastel de Nata', 'active' => 1, 'created_at' => null]);
});

it('should return the correct payload to mailable', function () {
    $mailable = new TestMail();

    $frame = [
        'file' => 'Test',
        'line' => 1,
    ];

    $laradumps = new LaraDumps();
    $payload = new MailablePayload($mailable);
    $payload->setFrame($frame);

    $payload = $laradumps->send($payload, withFrame: false)->toArray();

    expect($payload)
        ->id->toBeUuid()
        ->type->toBe('mailable')
        ->and($payload['body']['subject'])
        ->toContain('An test mail')
        ->and($payload['body']['from'][0]['email'])
        ->toContain('from@example.com')
        ->and($payload['body']['to'][0]['email'])
        ->toContain('to@example.com');
})->group('mailable');

it('sends a test response as a key/value table', function () {
    $payload = TablePayload::pairs(['Status' => 200, 'Data' => ['name' => 'Luan']], 'Test Response');

    expect($payload->type())->toBe('table')
        ->and($payload->content()['rows'][0])->toBe(['Status', 200])
        ->and($payload->content()['rows'][1][1]['ld']['k'])->toBe([['name', 'Luan']]);
});

it('should return the correct markdown payload to dump', function () {
    $args = '# Hi, Anand Pilania!';

    $frame = [
        'file' => 'Test',
        'line' => 1,
    ];

    $laradumps = new LaraDumps();
    $payload = new MarkdownPayload($args);
    $payload->setFrame($frame);

    $payload = $laradumps->send($payload, withFrame: false)->toArray();

    expect($payload)
        ->id->toBeUuid()
        ->type->toBe('dump')
        ->src->toBe(['file' => 'Test', 'line' => 1])
        ->and($payload['body']['dump'])
        ->toContain(
            '<h1>Hi, Anand Pilania!</h1>'
        );
});

it('should return the correct logs to bump', function () {
    $exception = new Exception('This is a test exception.');

    $message = new MessageLogged(
        'error',
        'A critical error occurred.',
        ['exception' => $exception]
    );

    $frame = [
        'file' => 'Test',
        'line' => 1,
    ];

    $laradumps = new LaraDumps();

    $log = [
        'message' => $message->message,
        'level' => $message->level,
        'context' => [],
    ];

    $payload = new LogPayload($log);
    $payload->setFrame($frame);

    $payload = $laradumps->send($payload, withFrame: false)->toArray();

    expect($payload)
        ->id->toBeUuid()
        ->type->toBe('log_application')
        ->body->toBe([
            'message' => 'A critical error occurred.',
            'level' => 'error',
            'context' => [],
        ])
        ->src->toBe(['file' => 'Test', 'line' => 1]);
});

it('sends a model with what is chained to it in one item, as the model was when dumped', function () {
    $sent = [];
    Capture::addSink(function (array $item) use (&$sent) {
        $sent[] = $item;
    }, 'model-chain-test');

    $dish = Dish::query()->first();
    $dump = ds($dish)->label('Dish')->danger()->trace();
    $dish->name = 'Changed later';
    unset($dump);
    Capture::reset();

    expect($sent)->toHaveCount(1)
        ->and($sent[0]['type'])->toBe('model')
        ->and($sent[0]['ui'])->toMatchArray(['label' => 'Dish', 'color' => 'red'])
        ->and($sent[0]['snippet'][0]['file'])->toBe(__FILE__)
        ->and(array_column($sent[0]['body']['attributes'][0]['ld']['k'], 1, 0)['name'])->toBe('Pastel de Nata');
});
