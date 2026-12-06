<?php

namespace LaraDumps\LaraDumps\Observers;

use Illuminate\Mail\Events\MessageSent;
use Illuminate\Mail\SentMessage;
use Illuminate\Notifications\Events\NotificationSent;
use Illuminate\Support\Facades\Event;
use LaraDumps\LaraDumps\LaraDumps;
use LaraDumps\LaraDumps\Lens\Lens;
use LaraDumps\LaraDumps\Payloads\MailPayload;
use LaraDumps\LaraDumpsCore\Actions\WireEncoder;
use LaraDumps\LaraDumpsCore\Payloads\Payload;

class MailObserver extends BaseObserver
{
    private const int MAX_SEEN = 100;

    protected bool $lensOnly = false;

    /** @var array<string, true> */
    private array $seenMessageIds = [];

    public function register(): void
    {
        Event::listen(MessageSent::class, $this->timed(fn (MessageSent $event) => $this->handleMessageSent($event)));
        Event::listen(NotificationSent::class, $this->timed(fn (NotificationSent $event) => $this->handleNotificationSent($event)));
    }

    private function handleMessageSent(MessageSent $event): void
    {
        if (! $this->shouldObserve('mail') || (! $this->isEnabled('mail') && (Lens::full('mail') || ! Lens::recordsTab('mail')))) {
            return;
        }

        $this->remember($event->sent->getMessageId());

        $payload = new MailPayload(
            $event->sent,
            WireEncoder::encode($event->data),
            $event->sent->getMessageId()
        );

        $this->capture('mail', $payload, fn (): Payload => (new LaraDumps())->send($payload, queue: true));
    }

    private function handleNotificationSent(NotificationSent $event): void
    {
        if (! $this->shouldObserve('mail') || (! $this->isEnabled('mail') && (Lens::full('mail') || ! Lens::recordsTab('mail')))) {
            return;
        }

        if (! $this->isValidSentMessage($event->response)) {
            return;
        }

        /** @var SentMessage $sentMessage */
        $sentMessage = $event->response;

        if (isset($this->seenMessageIds[$sentMessage->getMessageId()])) {
            return;
        }

        $details = WireEncoder::encode([
            'notifiable' => $event->notifiable,
            'notification' => $event->notification,
            'channel' => $event->channel,
        ]);

        $payload = new MailPayload(
            $sentMessage,
            $details,
            $sentMessage->getMessageId(),
            label: $event->channel
        );

        $this->capture('mail', $payload, fn (): Payload => (new LaraDumps())->send($payload, queue: true));
    }

    private function remember(string $messageId): void
    {
        if (count($this->seenMessageIds) >= self::MAX_SEEN) {
            array_shift($this->seenMessageIds);
        }

        $this->seenMessageIds[$messageId] = true;
    }

    private function isValidSentMessage(mixed $response): bool
    {
        return $response instanceof SentMessage;
    }
}
