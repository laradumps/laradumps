<?php

declare(strict_types=1);

namespace LaraDumps\LaraDumps\Lens\Plugins;

use LaraDumps\LaraDumps\Lens\{LensPlugin, LensPlugins};

final class LivewirePlugin implements LensPlugin
{
    public function id(): string
    {
        return 'livewire';
    }

    public function label(): string
    {
        return 'Livewire';
    }

    public function register(): void
    {
        LensPlugins::clientScript(
            'livewire',
            'livewire.js',
            static fn (string $html): bool => str_contains($html, 'wire:snapshot="')
        );
    }

    /** @return list<string> */
    public function detects(): array
    {
        return ['livewire/livewire'];
    }
}
