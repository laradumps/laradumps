<?php

declare(strict_types=1);

namespace LaraDumps\LaraDumps\Lens;

use Illuminate\Foundation\DevCommands;
use LaraDumps\LaraDumpsCore\Actions\Config;

/**
 * Adds a "lens" tab to php artisan dev (Laravel 13+), running lens:watch in line mode.
 * The provider calls it only when Lens can record (APP_DEBUG on, lens.enabled not false);
 * lens.dev_tab: false in laradumps.yaml turns it off.
 */
final class LensDevTab
{
    public static function register(): void
    {
        if (! class_exists(DevCommands::class) || Config::get('lens.dev_tab', true) === false) {
            return;
        }

        DevCommands::artisan('lens:watch', 'lens')->purple();
    }
}
