<?php

namespace LaraDumps\LaraDumps\Observers;

use Illuminate\Queue\Events\{JobExceptionOccurred, JobFailed, JobProcessed, JobProcessing, JobQueued};
use Illuminate\Queue\Jobs\Job;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Event;
use LaraDumps\LaraDumps\LaraDumps;
use LaraDumps\LaraDumps\Lens\LensJobs;
use LaraDumps\LaraDumps\Payloads\JobPayload;
use LaraDumps\LaraDumps\Support\JobContext;
use LaraDumps\LaraDumpsCore\Payloads\Payload;
use LaraDumps\LaraDumpsCore\Support\CodeSnippet;
use Laravel\Horizon\Horizon;

class JobsObserver extends BaseObserver
{
    protected bool $lensOnly = false;

    public function register(): void
    {
        Event::listen([
            JobQueued::class,
            JobProcessing::class,
            JobProcessed::class,
            JobFailed::class,
        ], fn (object $event) => $this->handle($event));

        Event::listen(JobExceptionOccurred::class, function (JobExceptionOccurred $event): void {
            LensJobs::track($event);
            $this->endContext($event);
        });
    }

    private function handle(object $event): void
    {
        $forLens = LensJobs::track($event);

        try {
            $this->observe($event, $forLens);
        } finally {
            if ($event instanceof JobProcessed || $event instanceof JobFailed) {
                $this->endContext($event);
            }
        }
    }

    private function endContext(object $event): void
    {
        if (JobContext::current() !== null) {
            JobContext::pop($this->extractJobPayloadAttribute($event, 'uuid'));
        }
    }

    private function observe(object $event, bool $forLens): void
    {
        if (! $this->shouldObserve('jobs') || ($forLens && ! $this->isEnabled('jobs'))) {
            return;
        }

        if ($event instanceof JobProcessing) {
            JobContext::push(
                $this->extractJobPayloadAttribute($event, 'uuid'),
                $this->extractJobPayloadAttribute($event, 'displayName')
            );
        }

        $payload = $this->generatePayload($event);

        if ($event instanceof JobFailed) {
            $exception = $event->exception;
            $snippet = (new CodeSnippet())->fromDebugBacktrace($exception->getTrace());
            $payload->setCodeSnippet($snippet);
        }

        $this->capture('jobs', $payload, fn () => $this->sendPayload($payload));
    }

    private function generatePayload(object $event): Payload
    {
        $className = $event::class;
        $job = $this->extractJob($event);

        $jobId = $this->extractJobPayloadAttribute($event, 'uuid');
        $displayName = $this->extractJobPayloadAttribute($event, 'displayName');

        return new JobPayload(
            job: $job,
            status: $this->getLabelClassNameBased($className),
            jobId: $jobId,
            displayName: $displayName,
            exceptionMessage: $event instanceof JobFailed ? $event->exception->getMessage() : '',
            horizon: $this->horizonUrl($event),
        );
    }

    private function horizonUrl(object $event): ?string
    {
        $connection = $event->connectionName ?? null;

        if (! class_exists(Horizon::class) || ! is_string($connection) || config("queue.connections.{$connection}.driver") !== 'redis') {
            return null;
        }

        $rawPath = config('horizon.path', 'horizon');
        $path = trim(is_string($rawPath) ? $rawPath : 'horizon', '/');
        $domain = config('horizon.domain');

        if (! is_string($domain) || $domain === '') {
            return url($path);
        }

        $appUrl = config('app.url');
        $parsed = parse_url(is_string($appUrl) ? $appUrl : '', PHP_URL_SCHEME);
        $scheme = is_string($parsed) && $parsed !== '' ? $parsed : 'https';

        return "{$scheme}://{$domain}/{$path}";
    }

    private function extractJob(object $event): mixed
    {
        if (! isset($event->job)) {
            return $event;
        }

        /** @phpstan-ignore-next-line  */
        if ($event->job instanceof Job && method_exists($event->job, 'payload')) {
            $payload = $event->job->payload();

            if (! isset($payload['data']['command'])) {
                return $event->job;
            }

            $command = $payload['data']['command'];

            return rescue(
                static fn (): mixed => is_string($command) && str_starts_with($command, 'O:')
                    ? unserialize($command, ['allowed_classes' => true])
                    : Arr::except($payload, 'data.command'),
                static fn (): array => Arr::except($payload, 'data.command'),
                report: false
            );
        }

        return $event->job;
    }

    private function extractJobPayloadAttribute(object $event, string $attribute): string
    {
        if (method_exists($event, 'payload')) {
            return $this->attributeFromPayload($event->payload(), $attribute) ?? 'unknown';
        }

        $job = property_exists($event, 'job') ? $event->job : null;
        if (is_object($job) && method_exists($job, 'payload')) {
            return $this->attributeFromPayload($job->payload(), $attribute) ?? 'unknown';
        }

        return 'unknown';
    }

    private function attributeFromPayload(mixed $payload, string $attribute): ?string
    {
        if (is_array($payload) && is_string($payload[$attribute] ?? null)) {
            return $payload[$attribute];
        }

        return null;
    }

    private function getLabelClassNameBased(string $className): string
    {
        return match ($className) {
            JobQueued::class => 'Queued',
            JobProcessing::class => 'Processing',
            JobProcessed::class => 'Processed',
            JobFailed::class => 'Failed',
            default => 'Stale',
        };
    }

    private function sendPayload(Payload $payload): void
    {
        (new LaraDumps())->send($payload, queue: true);
    }
}
