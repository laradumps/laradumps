<?php

declare(strict_types=1);

namespace LaraDumps\LaraDumps\Lens\Plugins;

use LaraDumps\LaraDumps\Lens\LensPlugin;
use LaraDumps\LaraDumps\Observers\BrainObserver;

final class BrainPlugin implements LensPlugin
{
    public function id(): string
    {
        return 'brain';
    }

    public function label(): string
    {
        return 'Brain';
    }

    public function register(): void
    {
        app(BrainObserver::class)->register();
    }

    /** @return list<string> */
    public function detects(): array
    {
        return ['r2luna/brain'];
    }
}
