<?php

declare(strict_types=1);

namespace LaraDumps\LaraDumps\Lens\Plugins;

use LaraDumps\LaraDumps\Lens\{LensPlugin, LensPlugins};

final class InertiaPlugin implements LensPlugin
{
    public function id(): string
    {
        return 'inertia';
    }

    public function label(): string
    {
        return 'Inertia';
    }

    public function register(): void
    {
        LensPlugins::clientScript(
            'inertia',
            'inertia.js',
            static fn (string $html): bool => str_contains($html, 'data-page="{') || str_contains($html, 'type="application/json">{"component"')
        );
    }

    /** @return list<string> */
    public function detects(): array
    {
        return ['inertiajs/inertia-laravel'];
    }
}
