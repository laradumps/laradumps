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
        return new ItemPayload('http', array_filter([
            'call_id' => $callId,
            'phase' => 'request',
            'method' => $request->method(),
            'url' => $request->url(),
            'type' => $this->getRequestType($request),
            'headers' => WireEncoder::encode($this->redact($request->headers()))[0],
            'data' => WireEncoder::encode($this->redact($request->data()))[0],
            'body' => $this->redact($request->body()),
        ], static fn (mixed $value): bool => $value !== null), (string) $this->label);
    }

    private function createResponsePayload(Request $request, Response $response, ?string $callId = null): Payload
    {
        $stats = $response->handlerStats();

        return new ItemPayload('http', [
            ...($callId !== null ? ['call_id' => $callId] : []),
            'phase' => 'response',
            'method' => $request->method(),
            'url' => $request->url(),
            'status' => $response->status(),
            'ok' => $response->successful(),
            'real' => $stats !== [],
            'headers' => WireEncoder::encode($this->redact($response->headers()))[0],
            'body' => WireEncoder::encode($this->redact($this->getResponseBody($response)))[0],
            'cookies' => WireEncoder::encode($this->redact($response->cookies()->toArray()))[0],
            'size' => $stats['size_download'] ?? null,
            'connect_time' => $stats['connect_time'] ?? null,
            'duration' => $stats['total_time'] ?? null,
            'request_size' => $stats['request_size'] ?? null,
        ], (string) $this->label);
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
