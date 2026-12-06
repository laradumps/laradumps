<?php

namespace LaraDumps\LaraDumps\Profile;

class ProfileEntry
{
    public string $id;

    public ?float $selfDurationMs = null;

    public ?string $originClass = null;

    public ?string $originMethod = null;

    public ?string $originFile = null;

    public ?int $originLine = null;

    public function __construct(
        public string $type,
        public string $name,
        public float $startMs,
        public ?float $durationMs = null,
        public ?string $parentId = null,
        public array $metadata = [],
        ?array $origin = null
    ) {
        $this->id = uniqid('pe_', true);

        if ($origin !== null) {
            $this->originClass = $origin['class'] ?? null;
            $this->originMethod = $origin['method'] ?? null;
            $this->originFile = $origin['file'] ?? null;
            $this->originLine = $origin['line'] ?? null;
        }
    }

    public function stop(float $endMs): void
    {
        $this->durationMs = $endMs - $this->startMs;
    }

    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'type' => $this->type,
            'name' => $this->name,
            'start_ms' => $this->startMs,
            'duration_ms' => $this->durationMs !== null ? round($this->durationMs, 3) : null,
            'self_duration_ms' => $this->selfDurationMs !== null ? round($this->selfDurationMs, 3) : null,
            'parent_id' => $this->parentId,
            'metadata' => $this->metadata,
            'origin' => [
                'class' => $this->originClass,
                'method' => $this->originMethod,
                'file' => $this->originFile,
                'line' => $this->originLine,
            ],
        ];
    }
}
