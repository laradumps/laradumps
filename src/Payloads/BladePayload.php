<?php

declare(strict_types=1);

namespace LaraDumps\LaraDumps\Payloads;

use LaraDumps\LaraDumpsCore\Actions\WireEncoder;
use LaraDumps\LaraDumpsCore\Payloads\Payload;

class BladePayload extends Payload
{
    public function __construct(
        public mixed $dump,
    ) {
        [$pre] = WireEncoder::encode($this->dump);

        $this->dump = $pre;
    }

    public function type(): string
    {
        return 'dump';
    }

    public function content(): array
    {
        return [
            'dump' => $this->dump,
        ];
    }
}
