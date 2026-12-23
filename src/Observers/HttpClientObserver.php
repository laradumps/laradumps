<?php

namespace LaraDumps\LaraDumps\Observers;

use Illuminate\Http\Client\Events\{RequestSending, ResponseReceived};
use Illuminate\Http\Client\{Request, Response};
use Illuminate\Support\Facades\Event;
use LaraDumps\LaraDumps\LaraDumps;
use LaraDumps\LaraDumpsCore\Actions\{Redact, WireEncoder};
use LaraDumps\LaraDumpsCore\Payloads\{ItemPayload, Payload};
use Spatie\Backtrace\{Backtrace, Frame};
use WeakMap;

class HttpClientObserver extends BaseObserver
{
    protected bool $lensOnly = false;

    /** @var WeakMap<Request, array{id: string, frame: ?array{file: string, line: int}}> */
    private WeakMap $pendingCalls;

    /** @api */
    public function __construct()
    {
        $this->pendingCalls = new WeakMap();
    }

    public function register(): void
    {
        Event::listen(RequestSending::class, $this->timed(fn (RequestSending $event) => $this->handleRequestEvent($event)));
        Event::listen(ResponseReceived::class, $this->timed(fn (ResponseReceived $event) => $this->handleResponseEvent($event)));
    }

    private function handleRequestEvent(RequestSending $event): void
    {
        if (! $this->shouldObserve('http')) {
            return;
        }

        $call = [
            'id' => bin2hex(random_bytes(8)),
            'frame' => $this->resolveFrame(),
        ];
        $this->pendingCalls[$event->request] = $call;

        $payload = $this->createRequestPayload($event->request, $call['id']);
        if ($call['frame'] !== null) {
            $payload->setFrame($call['frame']);
        }

        $this->sendPayload($payload);
    }

    private function handleResponseEvent(ResponseReceived $event): void
    {
        if (! $this->shouldObserve('http')) {
            return;
        }

        $call = $this->pendingCalls[$event->request] ?? null;
        unset($this->pendingCalls[$event->request]);

        $payload = $this->createResponsePayload($event->request, $event->response, $call['id'] ?? null);
        if (($call['frame'] ?? null) !== null) {
            $payload->setFrame($call['frame']);
        }

        $this->sendPayload($payload);
    }

    private function createRequestPayload(Request $request, ?string $callId = null): Payload
    {
        $data = $this->requestData($request);

        return new ItemPayload('http', array_filter([
            'call_id' => $callId,
            'phase' => 'request',
            'method' => $request->method(),
            'url' => $this->requestUrl($request),
            'type' => $this->getRequestType($request),
            'headers' => WireEncoder::encode($this->redact($request->headers()))[0],
            'data' => WireEncoder::encode($data)[0],
            'body' => $this->requestBody($request, $data),
        ], static fn (mixed $value): bool => $value !== null), (string) $this->label);
    }

    private function createResponsePayload(Request $request, Response $response, ?string $callId = null): Payload
    {
        $stats = $response->handlerStats();

        return new ItemPayload('http', [
            ...($callId !== null ? ['call_id' => $callId] : []),
            'phase' => 'response',
            'method' => $request->method(),
            'url' => $this->requestUrl($request),
            'status' => $response->status(),
            'ok' => $response->successful(),
            'real' => $stats !== [],
            'headers' => WireEncoder::encode($this->redact($response->headers()))[0],
            'body' => WireEncoder::encode($this->redact($this->getResponseBody($response)))[0],
            'cookies' => WireEncoder::encode($this->maskedCookies($response))[0],
            'size' => $stats['size_download'] ?? null,
            'connect_time' => $stats['connect_time'] ?? null,
            'duration' => $stats['total_time'] ?? null,
            'request_size' => $stats['request_size'] ?? null,
        ], (string) $this->label);
    }

    private function requestUrl(Request $request): mixed
    {
        return $this->redact(preg_replace('~://[^/?#@]*@~', '://'.Redact::REDACTED.'@', $request->url(), 1));
    }

    private function requestData(Request $request): mixed
    {
        if (! $request->isMultipart()) {
            return $this->redact($request->data());
        }

        return array_map(function (mixed $part): mixed {
            if (! is_array($part) || ! is_scalar($part['name'] ?? null)) {
                return $this->redact($part);
            }

            $contents = $this->redact([(string) $part['name'] => $part['contents'] ?? null]);

            return [...$part, 'contents' => is_array($contents) ? reset($contents) : null];
        }, $request->data());
    }

    private function requestBody(Request $request, mixed $data): mixed
    {
        if ($request->isMultipart()) {
            return null;
        }

        return $request->isJson() && $data !== $request->data()
            ? json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)
            : $this->redact($request->body());
    }

    /** @return list<array<mixed>> */
    private function maskedCookies(Response $response): array
    {
        return array_map(
            static fn (array $cookie): array => [...$cookie, 'Value' => Redact::REDACTED],
            array_values($response->cookies()->toArray())
        );
    }

    private function getRequestType(Request $request): string
    {
        return match (true) {
            $request->isJson() => 'Json',
            $request->isMultipart() => 'Multipart',
            default => 'Form',
        };
    }

    private function getResponseBody(Response $response): mixed
    {
        $stream = $response->toPsrResponse()->getBody();
        if (! $stream->isSeekable()) {
            return 'Stream Response';
        }
        $body = rescue(fn () => $response->json(), $response->body(), report: false);

        $stream->rewind();

        return $body;
    }

    private function redact(mixed $value): mixed
    {
        return Redact::apply($value)['value'];
    }

    /** @return ?array{file: string, line: int} */
    private function resolveFrame(): ?array
    {
        /** @var ?Frame $frame */
        $frame = collect(Backtrace::create()->frames())
            ->first(function (Frame $frame): bool {
                if (! $frame->applicationFrame) {
                    return false;
                }

                $class = $frame->class ?? '';
                $file = $frame->file;

                return ! str_starts_with($class, 'Illuminate\\Http\\Client\\')
                    && ! str_starts_with($class, 'GuzzleHttp\\')
                    && ! str_starts_with($class, 'LaraDumps\\LaraDumps\\')
                    && ! str_contains($file, 'vendor');
            });

        return $frame !== null ? ['file' => $frame->file, 'line' => $frame->lineNumber] : null;
    }

    private function sendPayload(Payload $payload): void
    {
        $this->capture('http', $payload, fn (): Payload => (new LaraDumps())->send($payload, withFrame: false, queue: true));
    }
}
