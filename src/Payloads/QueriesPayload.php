<?php

declare(strict_types=1);

namespace LaraDumps\LaraDumps\Payloads;

use LaraDumps\LaraDumpsCore\Payloads\Payload;

class QueriesPayload extends Payload
{
    public function __construct(
        private readonly array $queries = [],
        private readonly string $screen = 'queries',
        private readonly string $label = ''
    ) {}

    public function type(): string
    {
        return 'queries';
    }

    public function content(): array
    {
        return $this->queries;
    }

    public function screen(): ?string
    {
        return $this->screen;
    }

    public function label(): ?string
    {
        return $this->label;
    }
}
