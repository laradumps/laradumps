<?php

use Illuminate\Console\Events\CommandStarting;
use LaraDumps\LaraDumps\Lens\{Lens, LensConsole};
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\NullOutput;

afterEach(function () {
    LensConsole::reset();
    Lens::end();
});

it('does not record framework and package housekeeping commands, but records the app ones', function (string $command, bool $recorded) {
    $starting = new CommandStarting($command, new ArrayInput([]), new NullOutput());
    $start = new ReflectionMethod(LensConsole::class, 'start');
    $start->invoke(null, $starting);

    expect(LensConsole::active())->toBe($recorded);
})->with([
    ['vendor:publish', false],
    ['config:cache', false],
    ['optimize:clear', false],
    ['ds:init', false],
    ['lens:queries', false],
    ['migrate', false],
    ['migrate:fresh', false],
    ['db:seed', false],
    ['app:sync', true],
]);
