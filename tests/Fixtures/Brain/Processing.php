<?php

namespace Brain\Actions\Events;

class Processing
{
    public function __construct(public string $action, public mixed $payload = null, public ?string $workflow = null, public ?string $runWorkflowId = null, public array $meta = []) {}
}

class Processed extends Processing {}
