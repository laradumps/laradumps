<?php

declare(strict_types=1);

namespace LaraDumps\LaraDumps\Payloads;

use Illuminate\Database\Eloquent\Model;
use LaraDumps\LaraDumpsCore\Actions\WireEncoder;
use LaraDumps\LaraDumpsCore\Payloads\Payload;

class ModelPayload extends Payload
{
    public function __construct(
        protected Model $model,
    ) {}

    public function type(): string
    {
        return 'model';
    }

    /** @return array<string, mixed> */
    public function content(): array
    {
        $relations = $this->model->relationsToArray();

        return [
            'relations' => $relations !== [] ? WireEncoder::encode($relations) : [],
            'className' => $this->model::class,
            'attributes' => WireEncoder::encode($this->model->attributesToArray()),
        ];
    }
}
