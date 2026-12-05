<?php

declare(strict_types=1);

namespace LaraDumps\LaraDumps\Payloads;

use Illuminate\Support\Facades\Context;
use LaraDumps\LaraDumpsCore\Payloads\Payload;

class ContextPayload extends Payload
{
    public function __construct(
        public string|array $keys,
    ) {}

    public function type(): string
    {
        return 'context';
    }

    public function content(): array
    {
        $raw = is_array($this->keys) && isset($this->keys[0]) && is_array($this->keys[0]) ? $this->keys[0] : $this->keys;
        $keys = array_values(array_filter(is_array($raw) ? $raw : [$raw], is_string(...)));

        return [
            'context' => $keys !== []
                ? Context::only($keys)
                : Context::all(),
        ];
    }

    public function label(): ?string
    {
        return 'Dumped Context';
    }
}
