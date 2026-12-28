<?php

declare(strict_types=1);

namespace LaraDumps\LaraDumps\Payloads;

use Illuminate\Database\Eloquent\Model;
use LaraDumps\LaraDumpsCore\Actions\WireEncoder;
use LaraDumps\LaraDumpsCore\Payloads\Payload;

class ModelPayload extends Payload
{
    /** @var array<string, mixed> */
    private readonly array $content;

    public function __construct(Model $model)
    {
        $relations = $model->relationsToArray();

        $this->content = [
            'relations' => $relations !== [] ? WireEncoder::encode($relations) : [],
            'className' => $model::class,
            'attributes' => WireEncoder::encode($model->attributesToArray()),
        ];
    }

    public function type(): string
    {
        return 'model';
    }

    /** @return array<string, mixed> */
    public function content(): array
    {
        return $this->content;
    }
}
