<?php

namespace LaraDumps\LaraDumps\Observers;

use Illuminate\Console\Events\CommandStarting;
use Illuminate\Console\Scheduling\{CallbackEvent, Event, Schedule};
use LaraDumps\LaraDumps\Lens\{Lens, LensStore};
use LaraDumps\LaraDumpsCore\Actions\Config;
use LaraDumps\LaraDumpsCore\Dispatcher\Capture;
use LaraDumps\LaraDumpsCore\Payloads\ItemPayload;

class ScheduledCommandObserver extends BaseObserver
{
    private bool $owned = false;

    public function register(): void
    {
        \Illuminate\Support\Facades\Event::listen(CommandStarting::class, function (CommandStarting $event): void {
            if (! Config::lensObserver('scheduled_commands') || ! Lens::enabledForWorker()) {
                return;
            }

            if ($event->command !== 'schedule:run' && $event->command !== 'schedule:finish') {
                return;
            }

            foreach (app(Schedule::class)->events() as $scheduled) {
                $scheduled->before(fn () => $this->open($scheduled));
                $scheduled->then(fn () => $this->close($scheduled));
            }
        });
    }

    public function open(Event $event): void
    {
        if ($event instanceof CallbackEvent && ! Lens::recording()) {
            Lens::begin(bin2hex(random_bytes(8)));
            $this->owned = true;
        }
    }

    public function close(Event $event): void
    {
        $owned = $this->owned;
        $this->owned = false;

        if (! $owned && ! Lens::recording()) {
            Lens::begin(bin2hex(random_bytes(8)));
            $owned = true;
        }

        Capture::record(Capture::item(new ItemPayload('schedule', [
            'command' => $this->name($event),
            'description' => $event->description,
            'expression' => $event->expression,
            'timezone' => $event->timezone instanceof \DateTimeZone ? $event->timezone->getName() : $event->timezone,
            'user' => $event->user,
            'exit_code' => $event->exitCode,
            'output' => $this->getEventOutput($event),
        ])));

        if (! $owned || ($pending = Lens::end()) === null) {
            return;
        }

        $desc = $event->description;
        LensStore::appendBackend([
            'id' => $pending['id'],
            'kind' => 'schedule',
            'method' => 'SCHEDULE',
            'path' => is_string($desc) && $desc !== '' ? $desc : $this->name($event),
            'route' => $this->name($event),
            'status' => ($event->exitCode ?? 0) === 0 ? 200 : 500,
            'duration_ms' => round((hrtime(true) - $pending['start_hrtime']) / 1e6, 2),
            'started_at' => $pending['started_at'],
            'payloads' => $pending['payloads'],
            'dropped' => $pending['dropped'],
            'summary' => $pending['summary'],
        ]);
    }

    private function name(Event $event): string
    {
        if ($event instanceof CallbackEvent) {
            return 'Closure';
        }

        $command = (string) $event->command;

        return (string) preg_replace("/^.*?['\"]?artisan['\"]?\\s+/", '', $command);
    }

    protected function getEventOutput(Event $event): ?string
    {
        if ($event->output === '' ||
            $event->output === $event->getDefaultOutput() ||
            $event->shouldAppendOutput ||
            ! file_exists($event->output)) {
            return '';
        }

        return trim((string) file_get_contents($event->output));
    }
}
