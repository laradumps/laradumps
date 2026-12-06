<?php

declare(strict_types=1);

namespace LaraDumps\LaraDumps\Lens;

use LaraDumps\LaraDumpsCore\Actions\Config;

final class LensYamlObservers
{
    /** @var list<string> */
    public const array KEYS = [
        'gate', 'cache', 'commands', 'scheduled_commands', 'livewire',
        'eloquent', 'events', 'views', 'notifications', 'request',
    ];

    /** @return array<string, bool> */
    public static function state(): array
    {
        $state = [];
        foreach (self::KEYS as $key) {
            $state[$key] = Config::lensObserver($key);
        }

        return $state;
    }

    public static function update(mixed $observer, mixed $enabled): ?string
    {
        $flag = filter_var($enabled, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
        if (! is_string($observer) || ! in_array($observer, self::KEYS, true) || $flag === null) {
            return 'Invalid observer update.';
        }

        if (! Config::exists()) {
            return 'laradumps.yaml not found.';
        }

        Config::set('lens.observers.'.$observer, $flag);

        return null;
    }
}
