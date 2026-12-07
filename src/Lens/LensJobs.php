<?php

namespace LaraDumps\LaraDumps\Lens;

use Illuminate\Queue\Events\{JobExceptionOccurred, JobFailed, JobProcessed, JobProcessing};
use Illuminate\Queue\Queue;
use Throwable;

final class LensJobs
{
    public const string PAYLOAD_KEY = 'laradumps_lens';

    /** @var null|array{uuid: ?string, request: ?string, backend: bool, record: string, name: string, queue: ?string} */
    private static ?array $capture = null;

    public static function register(): void
    {
        Queue::createPayloadUsing(static fn (): array => Lens::recordsTab('jobs')
            ? [self::PAYLOAD_KEY => ['request' => Lens::requestId(), 'muted' => Lens::mutedTabsList()] + (LensConsole::active() ? ['backend' => true] : [])]
            : []);
    }

    public static function track(object $event): bool
    {
        $status = self::eventStatus($event);
        if ($status === null) {
            return false;
        }

        try {
            return self::handleEvent($event, $status);
        } catch (Throwable) {
            return false;
        }
    }

    /** @param array<string, mixed> $payload */
    public static function isOwnStatus(array $payload): bool
    {
        return self::$capture !== null
            && ($payload['type'] ?? null) === 'jobs'
            && is_array($payload['body'] ?? null)
            && ($payload['body']['job_id'] ?? null) === self::$capture['uuid'];
    }

    private static function eventStatus(object $event): ?string
    {
        return match (true) {
            $event instanceof JobProcessing => 'Processing',
            $event instanceof JobProcessed => 'Processed',
            $event instanceof JobFailed, $event instanceof JobExceptionOccurred => 'Failed',
            default => null,
        };
    }

    private static function handleEvent(object $event, string $status): bool
    {
        $job = property_exists($event, 'job') && is_object($event->job) && method_exists($event->job, 'payload')
            ? $event->job
            : null;
        if ($job === null) {
            return false;
        }

        /** @var array<string, mixed> $payload */
        $payload = $job->payload();
        $uuid = is_string($payload['uuid'] ?? null) ? $payload['uuid'] : null;

        if (self::$capture !== null) {
            return self::finishIfMatching($event, $status, $uuid);
        }

        if (Lens::recording() || ! Lens::enabledForWorker()) {
            return false;
        }

        [$requestId, $muted, $backend] = self::tagOf($payload[self::PAYLOAD_KEY] ?? null);

        if ($requestId === null) {
            return self::startUnattachedJob($event, $payload, $status, $uuid);
        }

        return self::recordTaggedJob($event, $payload, $status, $uuid, $requestId, $muted, $backend);
    }

    private static function finishIfMatching(object $event, string $status, ?string $uuid): bool
    {
        if (self::$capture === null || $status === 'Processing' || $uuid !== self::$capture['uuid']) {
            return false;
        }

        self::finish($status, $event);

        return true;
    }

    /** @param array<string, mixed> $payload */
    private static function startUnattachedJob(object $event, array $payload, string $status, ?string $uuid): bool
    {
        if ($status !== 'Processing' || ! app()->runningInConsole() || app()->runningUnitTests()) {
            return false;
        }

        self::$capture = self::captureOf($event, $payload, $uuid, null, false);
        Lens::begin(self::$capture['record']);

        return true;
    }

    /**
     * @param  array<string, mixed>  $payload
     * @param  list<string>  $muted
     */
    private static function recordTaggedJob(
        object $event,
        array $payload,
        string $status,
        ?string $uuid,
        string $requestId,
        array $muted,
        bool $backend,
    ): bool {
        $line = ['job_id' => $uuid, 'status' => $status, 'at' => microtime(true), 'exception' => self::exceptionOf($event)];

        if ($status !== 'Processing') {
            LensStore::appendJob($requestId, $line);

            return true;
        }

        self::$capture = self::captureOf($event, $payload, $uuid, $requestId, $backend);
        Lens::begin(self::$capture['record'], muted: $muted);
        LensStore::appendJob($requestId, $line + ['record_id' => self::$capture['record']]);

        return true;
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array{uuid: ?string, request: ?string, backend: bool, record: string, name: string, queue: ?string}
     */
    private static function captureOf(object $event, array $payload, ?string $uuid, ?string $requestId, bool $backend): array
    {
        return [
            'uuid' => $uuid,
            'request' => $requestId,
            'backend' => $backend,
            'record' => bin2hex(random_bytes(8)),
            'name' => is_string($payload['displayName'] ?? null) ? $payload['displayName'] : 'Job',
            'queue' => $event instanceof JobProcessing ? $event->job->getQueue() : null,
        ];
    }

    private static function finish(string $status, object $event): void
    {
        $capture = self::$capture;
        self::$capture = null;
        $pending = Lens::end();

        if ($capture === null || $pending === null) {
            return;
        }

        $record = [
            'id' => $capture['record'],
            'kind' => 'job',
            'method' => 'JOB',
            'path' => $capture['name'],
            'route' => $capture['queue'],
            'status' => $status === 'Failed' ? 500 : 200,
            'duration_ms' => round((hrtime(true) - $pending['start_hrtime']) / 1e6, 2),
            'started_at' => $pending['started_at'],
            'parent' => $capture['request'],
            'job_id' => $capture['uuid'],
            'exception' => self::exceptionOf($event),
            'payloads' => $pending['payloads'],
            'dropped' => $pending['dropped'],
        ];

        if ($capture['request'] !== null) {
            LensStore::appendJob($capture['request'], [
                'job_id' => $capture['uuid'],
                'status' => $status,
                'at' => microtime(true),
                'exception' => $record['exception'],
                'record_id' => $capture['record'],
            ], $capture['backend'] ? null : array_diff_key($record, ['exception' => true]));
        }

        if ($capture['request'] === null || $capture['backend']) {
            LensStore::appendBackend($record + ['summary' => $pending['summary']]);
        }
    }

    /** @return array{0: ?string, 1: list<string>, 2: bool} */
    private static function tagOf(mixed $tag): array
    {
        if (is_string($tag)) {
            return [$tag, [], false];
        }

        if (! is_array($tag) || ! is_string($tag['request'] ?? null)) {
            return [null, [], false];
        }

        return [
            $tag['request'],
            Lens::mutedTabs(implode(',', array_filter((array) ($tag['muted'] ?? []), is_string(...)))),
            ($tag['backend'] ?? false) === true,
        ];
    }

    private static function exceptionOf(object $event): string
    {
        return ($event instanceof JobFailed || $event instanceof JobExceptionOccurred) ? $event->exception->getMessage() : '';
    }

    /** @api */
    public static function reset(): void
    {
        self::$capture = null;
    }
}
