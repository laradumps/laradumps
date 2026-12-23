<?php

namespace LaraDumps\LaraDumps\Observers;

use Illuminate\Broadcasting\BroadcastEvent;
use Illuminate\Notifications\Events\{NotificationFailed, NotificationSent};
use Illuminate\Queue\Events\JobQueued;
use Illuminate\Support\Facades\Event;
use LaraDumps\LaraDumps\Lens\Lens;
use LaraDumps\LaraDumpsCore\Actions\Config;

class NotificationObserver extends BaseObserver
{
    private const int MAX_ITEMS = 100;

    private ?string $enabledForRequest = null;

    private bool $enabledCache = false;

    private int $recorded = 0;

    private ?int $startedHr = null;

    public function register(): void
    {
        Event::listen(NotificationSent::class, $this->timed($this->recordSent(...)));
        Event::listen(NotificationFailed::class, $this->timed($this->recordFailed(...)));
        Event::listen(JobQueued::class, $this->timed(function (JobQueued $event): void {
            if ($event->job instanceof BroadcastEvent) {
                $this->recordBroadcast($event->job);
            }
        }));
    }

    private function recordSent(NotificationSent $event): void
    {
        if (! $this->shouldRecord()) {
            return;
        }

        $notifiable = is_object($event->notifiable)
            ? $event->notifiable::class.(method_exists($event->notifiable, 'getKey') ? '#'.$event->notifiable->getKey() : '')
            : gettype($event->notifiable);

        Lens::screen('notifications', 'Notifications', 'bolt')
            ->group('mail')
            ->row(
                cells: ['Notification', $event->notification::class, "{$event->channel} → {$notifiable}"],
                detail: [
                    'channel' => $event->channel,
                    'notification' => $event->notification,
                    'notifiable' => $notifiable,
                    'response' => is_scalar($event->response) ? $event->response : null,
                ],
                badge: 'success',
                duration: $this->elapsedMs(),
                columns: ['Kind', 'Name', 'Target'],
                at: Lens::sinceOriginMs(),
            );
    }

    private function recordFailed(NotificationFailed $event): void
    {
        if (! $this->shouldRecord()) {
            return;
        }

        Lens::screen('notifications', 'Notifications', 'bolt')
            ->group('mail')
            ->row(
                cells: ['Failed', $event->notification::class, $event->channel],
                detail: [
                    'channel' => $event->channel,
                    'notification' => $event->notification,
                    'data' => $event->data,
                ],
                badge: 'error',
                duration: $this->elapsedMs(),
                columns: ['Kind', 'Name', 'Target'],
                at: Lens::sinceOriginMs(),
            );
    }

    private function recordBroadcast(BroadcastEvent $job): void
    {
        if (! $this->shouldRecord()) {
            return;
        }

        $inner = is_object($job->event) ? $job->event : $job;
        $channels = method_exists($inner, 'broadcastOn') ? (array) $inner->broadcastOn() : [];
        $channelNames = array_map($this->formatBroadcastChannel(...), $channels);
        $target = implode(', ', $channelNames);

        Lens::screen('notifications', 'Notifications', 'bolt')
            ->group('mail')
            ->row(
                cells: ['Broadcast', $inner::class, $target !== '' ? $target : '—'],
                detail: $inner,
                badge: 'info',
                duration: $this->elapsedMs(),
                columns: ['Kind', 'Name', 'Target'],
                at: Lens::sinceOriginMs(),
            );
    }

    private function formatBroadcastChannel(mixed $channel): string
    {
        if (is_object($channel) && property_exists($channel, 'name') && is_string($channel->name)) {
            return $channel->name;
        }

        return is_string($channel) ? $channel : '';
    }

    private function elapsedMs(): ?float
    {
        return $this->startedHr !== null ? round((hrtime(true) - $this->startedHr) / 1e6, 2) : null;
    }

    private function shouldRecord(): bool
    {
        $requestId = Lens::requestId();
        if ($requestId === null || ! Lens::recordsTab('screen:notifications')) {
            return false;
        }

        if ($this->enabledForRequest !== $requestId) {
            $this->enabledForRequest = $requestId;
            $this->enabledCache = Config::lensObserver('notifications');
            $this->recorded = 0;
            $this->startedHr = hrtime(true);
        }

        if (! $this->enabledCache || $this->recorded >= self::MAX_ITEMS) {
            return false;
        }

        $this->recorded++;

        return true;
    }
}
