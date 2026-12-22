<?php

namespace LaraDumps\LaraDumps\Observers;

use Illuminate\Console\Events\CommandFinished;
use Illuminate\Support\Facades\Event;
use LaraDumps\LaraDumps\Lens\Lens;
use LaraDumps\LaraDumpsCore\Actions\{Config, Redact, WireEncoder};
use LaraDumps\LaraDumpsCore\Dispatcher\Capture;
use LaraDumps\LaraDumpsCore\Payloads\ItemPayload;

class CommandObserver extends BaseObserver
{
    public function register(): void
    {
        Event::listen(CommandFinished::class, fn (object $event) => $this->handle($event));
    }

    public function handle(object $event): void
    {
        if (! Lens::recording() || ! Config::lensObserver('commands')) {
            return;
        }

        Capture::record(Capture::item(new ItemPayload('command', [
            /* @phpstan-ignore-next-line */
            'command' => $event->command ?? $event->input->getArguments()['command'] ?? 'default',
            'exit_code' => $event->exitCode, /** @phpstan-ignore-line */
            'arguments' => WireEncoder::encode(Redact::apply($event->input->getArguments())['value'])[0], /** @phpstan-ignore-line */
            'options' => WireEncoder::encode(Redact::apply($event->input->getOptions())['value'])[0], /** @phpstan-ignore-line */
        ])));
    }
}
