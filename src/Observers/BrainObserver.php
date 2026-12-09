<?php

namespace LaraDumps\LaraDumps\Observers;

use Illuminate\Support\Facades\Event;
use LaraDumps\LaraDumps\LaraDumps;
use LaraDumps\LaraDumps\Lens\LensPlugins;
use LaraDumps\LaraDumps\Payloads\BrainPayload;
use LaraDumps\LaraDumpsCore\Actions\WireEncoder;
use LaraDumps\LaraDumpsCore\Payloads\Payload;
use ReflectionClass;
use Spatie\Backtrace\{Backtrace, Frame};

class BrainObserver extends BaseObserver
{
    protected bool $lensOnly = false;

    /** @var array<string, string> */
    private array $standaloneRuns = [];

    private bool $registered = false;

    public function enable(?string $label = ''): void
    {
        parent::enable($label);
        $this->register();
    }

    public function register(): void
    {
        if ($this->registered) {
            return;
        }

        if (! LensPlugins::isDetected('brain') && ! class_exists('Brain\\Workflows\\Events\\Processing') && ! class_exists('Brain\\Actions\\Events\\Processing')) {
            return;
        }

        $this->registered = true;

        Event::listen([
            'Brain\\Workflows\\Events\\*',
            'Brain\\Actions\\Events\\*',
        ], function (string $eventName, array $data): void {
            $event = $data[0] ?? null;
            if (is_object($event)) {
                $this->handle($event);
            }
        });
    }

    private function handle(object $event): void
    {
        if (! $this->shouldObserve('brain')) {
            return;
        }

        $vars = get_object_vars($event);
        $runWorkflowId = $vars['runWorkflowId'] ?? null;

        if (! is_string($runWorkflowId) || trim($runWorkflowId) === '') {
            $action = $vars['action'] ?? null;
            if (! is_string($action)) {
                return;
            }

            $runWorkflowId = $this->resolveStandaloneRunId($event, $action);
        }

        $frame = $this->resolveOriginFrame();
        $payload = $this->generatePayload($event, $vars, $runWorkflowId);

        $payload->setFrame($frame instanceof Frame ? [
            'file' => $frame->file,
            'line' => $frame->lineNumber,
        ] : [
            'file' => 'unknown',
            'line' => 0,
        ]);

        $this->capture('brain', $payload, fn (): Payload => (new LaraDumps())->send($payload, withFrame: false, queue: true));
    }

    private function resolveStandaloneRunId(object $event, string $action): string
    {
        if ((new ReflectionClass($event))->getShortName() === 'Processing') {
            return $this->standaloneRuns[$action] = 'action-'.bin2hex(random_bytes(8));
        }

        $runWorkflowId = $this->standaloneRuns[$action] ?? 'action-'.bin2hex(random_bytes(8));
        unset($this->standaloneRuns[$action]);

        return $runWorkflowId;
    }

    private function resolveOriginFrame(): ?Frame
    {
        $backtrace = Backtrace::create();

        /** @var ?Frame $frame */
        $frame = collect($backtrace->frames())
            ->filter(fn (Frame $frame): bool => $this->isUserApplicationFrame($frame))
            ->first();

        return $frame;
    }

    private function isUserApplicationFrame(Frame $frame): bool
    {
        if (! $frame->applicationFrame) {
            return false;
        }

        $class = $frame->class ?? '';
        $file = $frame->file;

        return ! str_contains($class, 'Brain\\Workflow')
            && ! str_contains($class, 'Brain\\Action')
            && ! str_contains($class, 'BrainObserver')
            && ! str_contains($file, 'vendor');
    }

    /** @param array<string, mixed> $vars */
    private function generatePayload(object $event, array $vars, string $runWorkflowId): Payload
    {
        $className = $event::class;
        $rawMeta = $vars['meta'] ?? [];
        $meta = is_array($rawMeta) ? $rawMeta : [];

        $brainClassName = match (true) {
            str_contains($className, 'Actions') && is_string($vars['action'] ?? null) => $vars['action'],
            str_contains($className, 'Workflows') && is_string($vars['workflow'] ?? null) => $vars['workflow'],
            default => 'Unknown',
        };

        return new BrainPayload(
            className: $brainClassName,
            runWorkflowId: $runWorkflowId,
            payload: WireEncoder::encode($vars['payload'] ?? null),
            meta: $meta,
            status: (new ReflectionClass($event))->getShortName(),
            type: 'action'
        );
    }
}
