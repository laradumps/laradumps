<?php

namespace LaraDumps\LaraDumps\Tests\Fixtures\Lens;

use LaraDumps\LaraDumps\Lens\LensPlugin;

final class DiscoveredPlugin implements LensPlugin
{
    public function id(): string
    {
        return 'discovered';
    }

    public function label(): string
    {
        return 'Discovered';
    }

    public function register(): void {}

    public function detects(): array
    {
        return [];
    }
}
