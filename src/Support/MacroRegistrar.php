<?php

declare(strict_types=1);

namespace LaraDumps\LaraDumps\Support;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\{Collection, Stringable};
use Illuminate\Testing\TestResponse;
use Illuminate\View\View;
use LaraDumps\LaraDumps\LaraDumps;
use LaraDumps\LaraDumps\Payloads\QueryPayload;
use LaraDumps\LaraDumpsCore\Actions\WireEncoder;
use LaraDumps\LaraDumpsCore\Payloads\{DumpPayload, TablePayload};
use Pest\Expectation;
use Symfony\Component\HttpFoundation\Response;

final class MacroRegistrar
{
    public static function register(): void
    {
        self::registerCollectionMacro();
        self::registerStringableMacro();
        self::registerQueryBuilderMacro();
        self::registerTestResponseMacro();
        self::registerPestExpectationMacro();
    }

    private static function registerCollectionMacro(): void
    {
        Collection::macro('ds', function (string $label = ''): object {
            /** @var Collection<int|string, mixed> $this */
            $laradumps = new LaraDumps();
            $laradumps->write($this->all());

            if ($label !== '') {
                $laradumps->label($label);
            }

            return $this;
        });
    }

    private static function registerStringableMacro(): void
    {
        Stringable::macro('ds', function (string $label = ''): object {
            /** @var Stringable $this */
            $laradumps = new LaraDumps();
            $laradumps->write((string) $this);

            if ($label !== '') {
                $laradumps->label($label);
            }

            return $this;
        });
    }

    private static function registerQueryBuilderMacro(): void
    {
        Builder::macro('ds', function (): object {
            /** @var Builder $this */
            $payload = new QueryPayload($this);

            $laradumps = new LaraDumps();
            $laradumps->send($payload);

            return $this;
        });
    }

    private static function registerTestResponseMacro(): void
    {
        TestResponse::macro('ds', function (): object {
            /** @var TestResponse<Response> $this */
            $data = $this->original instanceof View
                ? $this->original->getData()
                : $this->original;

            (new LaraDumps())->send(TablePayload::pairs([
                'Status' => $this->baseResponse->getStatusCode(),
                'Headers' => $this->headers->all(),
                'Data' => $data,
                'Exception' => $this->exceptions->all(),
            ], 'Test Response'));

            return $this;
        });
    }

    private static function registerPestExpectationMacro(): void
    {
        if (! runningInTest() || ! function_exists('expect')) {
            return;
        }

        expect()->extend('ds', function (): void {
            /** @var Expectation<mixed> $this */
            $frame = array_values(
                array_filter(debug_backtrace(), function (array $frame): bool {
                    return $frame['function'] === '__call' && $frame['class'] === Expectation::class; // @phpstan-ignore-line
                })
            )[0];

            $frame = [
                'file' => data_get($frame, 'file'),
                'line' => data_get($frame, 'line'),
            ];

            $laradumps = new LaraDumps();

            [$pre] = WireEncoder::encode($this->value);

            $payload = new DumpPayload($pre, variableType: gettype($this->value));

            $payload->setFrame($frame);
            $laradumps->send($payload, withFrame: false);
            $laradumps->label('Pest Expectation');
        });
    }
}
