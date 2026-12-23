<?php

namespace LaraDumps\LaraDumps\Profile;

use LaraDumps\LaraDumps\Lens\Lens;
use LaraDumps\LaraDumps\Profile\Tracing\ProfileTracer;
use LaraDumps\LaraDumpsCore\Actions\Config;

class ProfileManager
{
    private bool $isActive = false;

    private float $startTime = 0;

    private ?float $endTime = null;

    private ?string $label = null;

    private array $entries = [];

    private readonly ProfileStack $stack;

    private readonly int $maxEntries;

    private array $captureConfig = [];

    private ?string $rootEntryId = null;

    private ?string $contextEntryId = null;

    private float $overheadMs = 0.0;

    private ?int $lensOverheadFrom = null;

    private ?ProfileTracer $tracer = null;

    public function __construct()
    {
        $this->stack = new ProfileStack();
        $max = Config::get('app.observers.profiler.max_entries', 1000);
        $this->maxEntries = is_numeric($max) ? (int) $max : 1000;
        $this->loadCaptureConfig();
    }

    public function setTracer(?ProfileTracer $tracer): void
    {
        $this->tracer = $tracer;
    }

    public function tracer(): ?ProfileTracer
    {
        return $this->tracer;
    }

    /** @api */
    public function getStartTime(): float
    {
        return $this->startTime;
    }

    public function getRootEntryId(): ?string
    {
        return $this->rootEntryId;
    }

    public function setContextEntryId(?string $contextEntryId): void
    {
        $this->contextEntryId = $contextEntryId;
    }

    public function getContextEntryId(): ?string
    {
        return $this->contextEntryId;
    }

    private function loadCaptureConfig(): void
    {
        $this->captureConfig = [];

        foreach (['app', 'events', 'queries', 'eloquent', 'views', 'controller', 'http', 'cache', 'jobs', 'method'] as $type) {
            $this->captureConfig[$type] = boolval(Config::get("app.observers.profiler.capture.{$type}", true));
        }
    }

    public function start(?string $label = null): void
    {
        $this->isActive = true;
        $this->startTime = microtime(true) * 1000;
        $this->endTime = null;
        $this->label = $label ?? 'Profile at '.date('Y-m-d H:i:s');
        $this->entries = [];
        $this->stack->clear();
        $this->rootEntryId = null;
        $this->contextEntryId = null;
        $this->overheadMs = 0.0;
        $this->lensOverheadFrom = Lens::overheadNs();

        $rootEntry = new ProfileEntry(
            type: 'app',
            name: 'app(start)',
            startMs: 0,
            metadata: [
                'php_version' => PHP_VERSION,
                'laravel_version' => app()->version(),
            ]
        );

        $this->rootEntryId = $rootEntry->id;
        $this->entries[] = $rootEntry;
        $this->stack->push($rootEntry->id);
    }

    public function stop(): array
    {
        if (! $this->isActive) {
            return [];
        }

        $this->finalize();

        return $this->getProfileData();
    }

    /**
     * Close the measurement window (timing only) without building the payload.
     * The expensive serialization (getProfileData) is left for the caller to run
     * later — e.g. in the terminable phase — so it never rides the request.
     */
    public function finalize(): void
    {
        if (! $this->isActive) {
            return;
        }

        $this->endTime ??= microtime(true) * 1000;
        $this->overheadMs = $this->excludedMs();
        $this->lensOverheadFrom = null;

        foreach ($this->entries as $entry) {
            if ($entry->id === $this->rootEntryId && $entry->durationMs === null) {
                $entry->stop($this->adjustedTotalMs());
            }
        }

        $this->isActive = false;
        $this->stack->clear();
    }

    public function isActive(): bool
    {
        return $this->isActive;
    }

    public function shouldCapture(string $type): bool
    {
        return $this->captureConfig[$type] ?? true;
    }

    public function addEntry(ProfileEntry $entry): void
    {
        if (! $this->isActive) {
            return;
        }

        if (count($this->entries) >= $this->maxEntries) {
            return;
        }

        if ($entry->parentId === null && $this->stack->current() !== null) {
            $entry->parentId = $this->stack->current();
        }

        $this->entries[] = $entry;
    }

    /** @api */
    public function getCurrentParentId(): ?string
    {
        return $this->stack->current();
    }

    public function getElapsedMs(): float
    {
        if (! $this->isActive) {
            return 0;
        }

        return max(0.0, (microtime(true) * 1000) - $this->startTime - $this->excludedMs());
    }

    /** @api */
    public function getEntries(): array
    {
        return $this->entries;
    }

    public function getProfileData(): array
    {
        $wallDuration = $this->wallMs();

        $totalDuration = $this->adjustedTotalMs();

        $selfTimes = $this->computeSelfTimes();

        foreach ($this->entries as $entry) {
            $entry->selfDurationMs = $selfTimes[$entry->id] ?? null;
        }

        return [
            'profile_id' => uniqid('profile_', true),
            'label' => $this->label,
            'start_time' => $this->startTime,
            'end_time' => $this->endTime,
            'total_duration_ms' => round($totalDuration, 3),
            'wall_duration_ms' => round($wallDuration, 3),
            'overhead_ms' => round($this->excludedMs(), 3),
            'entries' => array_map(fn (ProfileEntry $e): array => $e->toArray(), $this->entries),
            'summary' => $this->buildSummary($selfTimes),
        ];
    }

    private function adjustedTotalMs(): float
    {
        return max(0.0, $this->wallMs() - $this->excludedMs());
    }

    private function wallMs(): float
    {
        return ($this->endTime ?? microtime(true) * 1000) - $this->startTime;
    }

    private function excludedMs(): float
    {
        if ($this->lensOverheadFrom === null) {
            return $this->overheadMs;
        }

        return $this->overheadMs + max(0, Lens::overheadNs() - $this->lensOverheadFrom) / 1e6;
    }

    public function addOverheadMs(float $ms): void
    {
        if ($ms > 0) {
            $this->overheadMs += $ms;
        }
    }

    /** @api */
    public function getOverheadMs(): float
    {
        return $this->excludedMs();
    }

    /** @return array<string, ?float> */
    private function computeSelfTimes(): array
    {
        $childrenSum = $this->sumChildrenDurations();
        $selfTimes = [];

        foreach ($this->entries as $entry) {
            if ($entry->durationMs === null) {
                $selfTimes[$entry->id] = null;

                continue;
            }

            $selfTimes[$entry->id] = max(0.0, $entry->durationMs - ($childrenSum[$entry->id] ?? 0.0));
        }

        return $selfTimes;
    }

    /** @return array<string, float> */
    private function sumChildrenDurations(): array
    {
        $entriesById = [];
        foreach ($this->entries as $entry) {
            $entriesById[$entry->id] = true;
        }

        $childrenSum = [];
        foreach ($this->entries as $entry) {
            if ($entry->durationMs === null || $entry->parentId === null || ! isset($entriesById[$entry->parentId])) {
                continue;
            }

            $childrenSum[$entry->parentId] = ($childrenSum[$entry->parentId] ?? 0.0) + $entry->durationMs;
        }

        return $childrenSum;
    }

    private function buildSummary(array $selfTimes): array
    {
        $summary = [
            'total_entries' => count($this->entries),
            'by_type' => [],
        ];

        foreach ($this->entries as $entry) {
            $summary['by_type'][$entry->type] ??= [
                'count' => 0,
                'total_duration_ms' => 0,
            ];

            $summary['by_type'][$entry->type]['count']++;

            $selfMs = $selfTimes[$entry->id] ?? null;

            if ($selfMs !== null) {
                $summary['by_type'][$entry->type]['total_duration_ms'] += $selfMs;
            }
        }

        foreach ($summary['by_type'] as $type => $data) {
            $summary['by_type'][$type]['total_duration_ms'] = round($data['total_duration_ms'], 3);
        }

        return $summary;
    }

    /** @api */
    public function getLabel(): ?string
    {
        return $this->label;
    }

    /** @api */
    public function clear(): void
    {
        $this->isActive = false;
        $this->startTime = 0;
        $this->endTime = null;
        $this->label = null;
        $this->entries = [];
        $this->stack->clear();
        $this->rootEntryId = null;
        $this->contextEntryId = null;
        $this->overheadMs = 0.0;
        $this->lensOverheadFrom = null;
    }

    public function measure(string $name, callable $callback, string $type = 'app', array $metadata = []): mixed
    {
        if (! $this->isActive || ! $this->tracer instanceof ProfileTracer) {
            return $callback();
        }

        $span = $this->tracer->beginScopedSpan($type, $name, $metadata);

        try {
            return $callback();
        } finally {
            $span->end();
        }
    }
}
