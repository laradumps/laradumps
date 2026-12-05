<?php

declare(strict_types=1);

namespace LaraDumps\LaraDumps\Payloads;

use LaraDumps\LaraDumpsCore\Actions\WireEncoder;
use LaraDumps\LaraDumpsCore\Payloads\Payload;

class JobPayload extends Payload
{
    public function __construct(
        public mixed $job,
        public string $status,
        public string $jobId,
        public string $displayName,
        public string $exceptionMessage = '',
        public ?string $horizon = null,
    ) {}

    public function type(): string
    {
        return 'jobs';
    }

    public function content(): array
    {
        return [
            'job' => WireEncoder::encode($this->job),
            'status' => $this->status,
            'job_id' => $this->jobId,
            'display_name' => $this->displayName,
            'exception_message' => $this->exceptionMessage,
            'horizon' => $this->horizon,
        ];
    }
}
