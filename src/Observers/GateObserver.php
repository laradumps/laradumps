<?php

namespace LaraDumps\LaraDumps\Observers;

use Illuminate\Auth\Access\Events\GateEvaluated;
use Illuminate\Auth\Access\Response;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Pivot;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Event;
use LaraDumps\LaraDumps\Lens\Lens;
use LaraDumps\LaraDumpsCore\Actions\Config;
use LaraDumps\LaraDumpsCore\Dispatcher\Capture;
use LaraDumps\LaraDumpsCore\Payloads\ItemPayload;

class GateObserver extends BaseObserver
{
    public function register(): void
    {
        Event::listen(GateEvaluated::class, $this->timed(fn (GateEvaluated $event) => $this->handle($event)));
    }

    public function handle(GateEvaluated $event): void
    {
        if (! Lens::recording() || ! Config::lensObserver('gate')) {
            return;
        }

        if (! $this->isEnabled('gate') && Capture::onlySink('lens')) {
            if (! Lens::recordsTab('auth')) {
                return;
            }

            if (Lens::full('auth')) {
                Lens::overflow('auth');

                return;
            }
        }

        Capture::record(Capture::item(new ItemPayload('gate', [
            'ability' => $event->ability,
            'result' => self::resultOf($event->result),
            'target' => self::targetOf($event->arguments),
        ])));
    }

    public static function targetOf(array $arguments): string
    {
        return collect($arguments)
            ->map(fn (mixed $argument): mixed => $argument instanceof Model ? self::formatModel($argument) : $argument)
            ->map(fn (mixed $a): string => is_scalar($a) ? (string) $a : get_debug_type($a))
            ->implode(', ');
    }

    public static function messageOf(null|bool|Response $result): string
    {
        return $result instanceof Response ? ($result->message() ?? '') : '';
    }

    public static function resultOf(null|bool|Response $result): string
    {
        if ($result instanceof Response) {
            return $result->allowed() ? 'allowed' : 'denied';
        }

        return $result === true ? 'allowed' : 'denied';
    }

    private static function formatModel(Model $model): string
    {
        $keys = $model instanceof Pivot && ! $model->incrementing
            ? [
                $model->getAttribute($model->getForeignKey()),
                $model->getAttribute($model->getRelatedKey()),
            ]
            : $model->getKey();

        $encodedKeys = array_map(self::normalizeKey(...), Arr::wrap($keys));

        return $model::class.':'.implode('_', $encodedKeys);
    }

    private static function normalizeKey(mixed $value): string|int
    {
        if ($value instanceof \BackedEnum) {
            return $value->value;
        }

        return is_scalar($value) ? (string) $value : get_debug_type($value);
    }
}
