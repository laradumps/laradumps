<?php

declare(strict_types=1);

namespace LaraDumps\LaraDumps\Lens;

interface LensScreenAdapter
{
    /** @api */
    public function id(): string;

    public function build(LensScreen $screen): void;
}
