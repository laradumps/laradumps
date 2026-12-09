<?php

use Brain\Actions\Events\{Processed, Processing};
use LaraDumps\LaraDumps\Lens\Lens;
use LaraDumps\LaraDumps\Observers\BrainObserver;

require_once __DIR__.'/../../Fixtures/Brain/Processing.php';

beforeEach(fn () => app(BrainObserver::class)->register());

afterEach(fn () => Lens::end());

it('records an action that runs outside a workflow under one run id', function () {
    Lens::begin('req_brain_action');
    event(new Processing('App\\Brain\\SendMail', ['to' => 'a']));
    event(new Processed('App\\Brain\\SendMail', ['to' => 'a']));
    $brain = array_values(array_filter(Lens::end()['payloads'], fn ($p) => $p['type'] === 'brain'));

    expect($brain)->toHaveCount(2)
        ->and($brain[0]['body']['run_workflow_id'])->toStartWith('action-')
        ->and($brain[1]['body']['run_workflow_id'])->toBe($brain[0]['body']['run_workflow_id']);
});

it('gives a new run id to an action whose earlier run never finished', function () {
    Lens::begin('req_brain_leak');
    event(new Processing('App\\Brain\\SendMail', []));
    event(new Processing('App\\Brain\\SendMail', []));
    $brain = array_values(array_filter(Lens::end()['payloads'], fn ($p) => $p['type'] === 'brain'));

    expect($brain[1]['body']['run_workflow_id'])->not->toBe($brain[0]['body']['run_workflow_id']);
});
