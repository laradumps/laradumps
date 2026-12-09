<?php

declare(strict_types=1);

namespace LaraDumps\LaraDumps\Lens;

interface LensVersionedPlugin
{
    public function apiVersion(): string;
}
