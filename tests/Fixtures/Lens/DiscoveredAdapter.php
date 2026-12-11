<?php

namespace LaraDumps\LaraDumps\Tests\Fixtures\Lens;

use LaraDumps\LaraDumps\Lens\{LensScreen, LensScreenAdapter};

final class DiscoveredAdapter implements LensScreenAdapter
{
    public function id(): string
    {
        return 'discovered-screen';
    }

    public function build(LensScreen $screen): void
    {
        $screen->kv(['From' => 'composer']);
    }
}
