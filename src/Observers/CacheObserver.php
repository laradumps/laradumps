<?php

namespace LaraDumps\LaraDumps\Observers;

use Illuminate\Cache\Events\{CacheEvent, CacheHit, CacheMissed, KeyForgotten, KeyWritten};
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Str;
use LaraDumps\LaraDumps\Lens\Lens;
use LaraDumps\LaraDumpsCore\Actions\{Config, WireEncoder};
use LaraDumps\LaraDumpsCore\Dispatcher\Capture;
use LaraDumps\LaraDumpsCore\Payloads\ItemPayload;

class CacheObserver extends BaseObserver
{
    protected array $hidden = [];

    private ?string $enabledForRequest = null;

    private bool $enabledCache = false;

    public function register(): void
    {
        Event::listen(CacheHit::class, $this->timed(fn (CacheHit $event) => $this->handleHit($event)));
        Event::listen(CacheMissed::class, $this->timed(fn (CacheMissed $event) => $this->handleMissed($event)));
        Event::listen(KeyForgotten::class, $this->timed(fn (KeyForgotten $event) => $this->handleForgotten($event)));
        Event::listen(KeyWritten::class, $this->timed(fn (KeyWritten $event) => $this->handleWritten($event)));
    }

    public function hidden(array $hidden = []): array
    {
        if ($hidden !== []) {
            $this->hidden = array_merge($hidden);
        }

        return $this->hidden;
    }

    public function handleHit(CacheHit $event): void
    {
        if (! $this->shouldRecord($event)) {
            return;
        }

        $this->recordCache($event, 'hit', ['value' => $this->formatValue($event)]);
    }

    public function handleMissed(CacheMissed $event): void
    {
        if (! $this->shouldRecord($event)) {
            return;
        }

        $this->recordCache($event, 'missed');
    }

    public function handleForgotten(KeyForgotten $event): void
    {
        if (! $this->shouldRecord($event)) {
            return;
        }

        $this->recordCache($event, 'forget');
    }

    public function handleWritten(KeyWritten $event): void
    {
        if (! $this->shouldRecord($event)) {
            return;
        }

        $this->recordCache($event, 'set', [
            'value' => $this->formatValue($event),
            'expiration' => $this->formatExpiration($event),
        ]);
    }

    private function shouldRecord(CacheEvent $event): bool
    {
        $requestId = Lens::requestId();
        if ($requestId === null || Lens::full('cache') || ! Lens::recordsTab('cache')) {
            return false;
        }

        if ($this->enabledForRequest !== $requestId) {
            $this->enabledForRequest = $requestId;
            $this->enabledCache = Config::lensObserver('cache');
        }

        return $this->enabledCache && ! $this->shouldIgnore($event);
    }

    private function recordCache(CacheEvent $event, string $op, array $extra = []): void
    {
        if (array_key_exists('value', $extra) && ! $this->plain($extra['value'])) {
            $extra['value'] = WireEncoder::encode($extra['value'])[0];
        }

        Capture::record(Capture::item(new ItemPayload('cache', [
            'op' => $op,
            'key' => $event->key,
            'store' => $event->storeName ?? null,
        ] + $extra)));
    }

    private function plain(mixed $value): bool
    {
        if ($value === null || is_scalar($value)) {
            return ! is_string($value) || strlen($value) <= 2000;
        }

        return is_array($value) && count($value) <= 20 && array_filter($value, fn (mixed $item): bool => $item !== null && ! is_scalar($item)) === [];
    }

    private function shouldIgnore(mixed $event): bool
    {
        return Str::is([
            'illuminate:queue:restart',
            'framework/schedule*',
            'telescope:*',
        ], $event->key); // @phpstan-ignore-line
    }

    private function shouldHideValue(mixed $event): bool
    {
        return Str::is($this->hidden(), $event->key); // @phpstan-ignore-line
    }

    private function formatValue(mixed $event): mixed
    {
        return $this->shouldHideValue($event)
            ? '********'
            : $event->value; // @phpstan-ignore-line
    }

    private function formatExpiration(KeyWritten $event): int|null|float
    {
        $vars = get_object_vars($event);
        if (array_key_exists('seconds', $vars)) {
            $seconds = $vars['seconds'];

            return is_int($seconds) || is_float($seconds) ? $seconds : null;
        }

        $minutes = $vars['minutes'] ?? 0;

        return (is_int($minutes) || is_float($minutes) ? $minutes : 0) * 60;
    }
}
