<?php

namespace LaraDumps\LaraDumps\Profile\Collectors;

use Illuminate\Queue\Events\{JobFailed, JobProcessed, JobProcessing, JobQueued};
use Illuminate\Support\Facades\Event;
use LaraDumps\LaraDumps\Profile\{ProfileManager, Tracing\ProfileSpan};

class JobCollector
{
    /** @var array<string, array{span: ProfileSpan, metadata: array}> */
    private array $processingJobs = [];

    public function __construct(
        private readonly ProfileManager $manager
    ) {}

    public function register(): void
    {
        Event::listen(JobQueued::class, fn (JobQueued $event) => $this->handleQueued($event));
        Event::listen(JobProcessing::class, fn (JobProcessing $event) => $this->handleProcessing($event));
        Event::listen(JobProcessed::class, fn (JobProcessed $event) => $this->handleProcessed($event));
        Event::listen(JobFailed::class, fn (JobFailed $event) => $this->handleFailed($event));
    }

    private function handleQueued(JobQueued $event): void
    {
        if (! $this->manager->isActive()) {
            return;
        }

        if (! $this->manager->shouldCapture('jobs')) {
            return;
        }

        $jobName = $this->getJobName($event);

        $metadata = [
            'job' => $jobName,
            'status' => 'queued',
            'connection' => $event->connectionName,
            'queue' => $event->queue ?? null,
        ];

        $this->manager->tracer()?->instantSpan('job', "job(queued: {$jobName})", 0, $metadata);
    }

    private function handleProcessing(JobProcessing $event): void
    {
        if (! $this->manager->isActive()) {
            return;
        }

        if (! $this->manager->shouldCapture('jobs')) {
            return;
        }

        $jobName = $this->getJobNameFromJob($event->job);
        $jobId = $event->job->getJobId();

        $metadata = [
            'job' => $jobName,
            'status' => 'processing',
            'job_id' => $jobId,
        ];

        $span = $this->manager->tracer()?->beginSpan('job', "job(processing: {$jobName})", $metadata);

        if ($span instanceof ProfileSpan) {
            $this->processingJobs[$jobId] = ['span' => $span, 'metadata' => $metadata];
        }
    }

    private function handleProcessed(JobProcessed $event): void
    {
        if (! $this->manager->isActive()) {
            return;
        }

        $this->finishJob($event->job->getJobId(), ['status' => 'processed']);
    }

    private function handleFailed(JobFailed $event): void
    {
        if (! $this->manager->isActive()) {
            return;
        }

        $this->finishJob($event->job->getJobId(), [
            'status' => 'failed',
            'exception' => $event->exception->getMessage(),
        ]);
    }

    private function finishJob(string $jobId, array $extraMetadata): void
    {
        if (! isset($this->processingJobs[$jobId])) {
            return;
        }

        $pending = $this->processingJobs[$jobId];
        unset($this->processingJobs[$jobId]);

        $this->manager->tracer()?->endSpan($pending['span'], array_merge($pending['metadata'], $extraMetadata));
    }

    private function getJobName(JobQueued $event): string
    {
        if (is_object($event->job)) {
            return class_basename($event->job::class);
        }

        return 'Unknown';
    }

    private function getJobNameFromJob(mixed $job): string
    {
        if (is_object($job) && method_exists($job, 'displayName')) {
            $name = $job->displayName();

            return class_basename(is_string($name) ? $name : 'Unknown');
        }

        if (is_object($job) && method_exists($job, 'resolveName')) {
            $name = $job->resolveName();

            return class_basename(is_string($name) ? $name : 'Unknown');
        }

        return 'Unknown';
    }
}
