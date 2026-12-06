<?php

declare(strict_types=1);

namespace LaraDumps\LaraDumps\Payloads;

use LaraDumps\LaraDumpsCore\Payloads\Payload;

/** @api */
class BrainPayload extends Payload
{
    public function __construct(
        public mixed $className = '',
        public string $runWorkflowId = '',
        public mixed $payload = null,
        public array $meta = [],
        public string $status = '',
        public string $type = 'workflow'
    ) {}

    public function type(): string
    {
        return 'brain';
    }

    public function content(): array
    {
        return [
            'className' => $this->className,
            'run_workflow_id' => $this->runWorkflowId,
            'payload' => $this->payload,
            'meta' => $this->meta,
            'status' => $this->status,
            'type' => $this->type,
        ];
    }
}
