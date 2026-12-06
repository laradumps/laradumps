<?php

declare(strict_types=1);

// Scoped to this package: laradumps-core sleeps on purpose (ui.sleep) and has its own tests.
arch('does not use debug functions')
    ->expect('LaraDumps\LaraDumps')
    ->not->toUse(['dd', 'dump', 'die', 'var_dump', 'sleep', 'exit']);

arch('payloads do not depend on commands or observers')
    ->expect('LaraDumps\LaraDumps\Payloads')
    ->not->toUse([
        'LaraDumps\LaraDumps\Commands',
        'LaraDumps\LaraDumps\Observers',
    ]);

arch('observers do not depend on commands')
    ->expect('LaraDumps\LaraDumps\Observers')
    ->not->toUse('LaraDumps\LaraDumps\Commands');

arch('profile does not depend on commands or observers')
    ->expect('LaraDumps\LaraDumps\Profile')
    ->not->toUse([
        'LaraDumps\LaraDumps\Commands',
        'LaraDumps\LaraDumps\Observers',
    ]);
