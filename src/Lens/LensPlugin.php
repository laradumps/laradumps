<?php

declare(strict_types=1);

namespace LaraDumps\LaraDumps\Lens;

interface LensPlugin
{
    public function id(): string;

    public function label(): string;

    public function register(): void;

    /** @return list<string> */
    public function detects(): array;
}
