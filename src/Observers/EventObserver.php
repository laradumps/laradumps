<?php

namespace LaraDumps\LaraDumps\Observers;

use Illuminate\Support\Facades\Event;
use LaraDumps\LaraDumps\Lens\Lens;
use LaraDumps\LaraDumpsCore\Actions\Config;

class EventObserver extends BaseObserver
{
    private const int MAX_EVENTS = 100;

    private const array IGNORED_PREFIXES = [
        'Illuminate\\Database\\Events\\',
        'Illuminate\\Cache\\Events\\',
        'Illuminate\\Redis\\Events\\',
        'Illuminate\\Log\\Events\\',
        'Illuminate\\Routing\\Events\\',
        'Illuminate\\Foundation\\Http\\Events\\',
        'Illuminate\\View\\',
        'Illuminate\\Console\\Events\\',
        'Symfony\\',
        'LaraDumps\\',
        'eloquent.',
        'bootstrapped:',
        'bootstrapping:',
        'composing:',
        'creating:',
        'creating ',
        'composing ',
    ];

    private const array DETAIL_IN_OWN_TAB = [
        'Illuminate\\Http\\Client\\Events\\',
        'Illuminate\\Mail\\Events\\',
        'Illuminate\\Notifications\\Events\\',
    ];

    private ?string $enabledForRequest = null;

    private bool $enabledCache = false;

    private int $recorded = 0;

    private ?int $startedHr = null;

    public function register(): void
    {
        Event::listen('*', $this->timed(function (string $eventName, array $payload): void {
            $this->record($eventName, $payload);
        }));
    }

    private function record(string $eventName, array $payload): void
    {
        if (! $this->shouldRecord($eventName) || $this->recorded >= self::MAX_EVENTS) {
            return;
        }

        $this->recorded++;
        $ms = $this->startedHr !== null ? round((hrtime(true) - $this->startedHr) / 1e6, 2) : null;
        $listeners = count(Event::getListeners($eventName));
        $detail = $this->detailOf($eventName, $payload);

        Lens::screen('events', 'Events', 'bolt')
            ->row(
                cells: [$eventName, $listeners === 1 ? '1 listener' : "{$listeners} listeners"],
                detail: $detail,
                badge: $listeners > 0 ? 'info' : null,
                duration: $ms,
                columns: ['Event', 'Listeners'],
                at: Lens::sinceOriginMs(),
            );
    }

    /** @param array<mixed> $payload */
    private function detailOf(string $eventName, array $payload): mixed
    {
        foreach (self::DETAIL_IN_OWN_TAB as $prefix) {
            if (str_starts_with($eventName, $prefix)) {
                return null;
            }
        }

        return array_is_list($payload) && count($payload) === 1 ? $payload[0] : ($payload === [] ? null : $payload);
    }

    private function shouldRecord(string $eventName): bool
    {
        $requestId = Lens::requestId();
        if ($requestId === null || ! Lens::recordsTab('screen:events')) {
            return false;
        }

        if ($this->enabledForRequest !== $requestId) {
            $this->enabledForRequest = $requestId;
            $this->enabledCache = Config::lensObserver('events');
            $this->recorded = 0;
            $this->startedHr = hrtime(true);
        }

        if (! $this->enabledCache) {
            return false;
        }

        foreach (self::IGNORED_PREFIXES as $prefix) {
            if (str_starts_with($eventName, $prefix)) {
                return false;
            }
        }

        return true;
    }
}
