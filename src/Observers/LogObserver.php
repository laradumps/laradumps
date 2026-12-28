<?php

namespace LaraDumps\LaraDumps\Observers;

use Closure;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Http\Request;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Queue\Events\{JobProcessed, JobProcessing};
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\{Context, DB, Event};
use Illuminate\Support\Str;
use LaraDumps\LaraDumps\LaraDumps;
use LaraDumps\LaraDumps\Lens\Lens;
use LaraDumps\LaraDumps\Payloads\LogPayload;
use LaraDumps\LaraDumpsCore\Actions\{Config, Redact, WireEncoder};
use LaraDumps\LaraDumpsCore\Payloads\Payload;
use LaraDumps\LaraDumpsCore\Support\CodeSnippet;

class LogObserver extends BaseObserver
{
    private const int MAX_QUERIES = 100;

    protected array $queries = [];

    public function register(): void
    {
        if (! $this->isEnabled('logs') && ! Lens::enabled() && ! Lens::enabledForWorker() && ! Lens::recordsTests()) {
            return;
        }

        Event::listen(MessageLogged::class, $this->timed($this->onMessageLogged(...)));
        Event::listen(QueryExecuted::class, $this->onQueryExecuted(...));
        Event::listen([JobProcessing::class, JobProcessed::class, 'Laravel\Octane\Events\RequestReceived'], fn () => $this->clearQueries());
    }

    private function onQueryExecuted(QueryExecuted $event): void
    {
        if (! $this->shouldObserve('logs')) {
            return;
        }

        $this->queries[] = [
            'connectionName' => $event->connectionName,
            'time' => $event->time,
            'sql' => $event->sql,
            'bindings' => $event->bindings,
        ];

        if (count($this->queries) > self::MAX_QUERIES) {
            array_shift($this->queries);
        }
    }

    private function onMessageLogged(MessageLogged $event): void
    {
        $level = $event->level;

        if (! $this->shouldObserve('logs')) {
            return;
        }

        if (! $this->shouldLogMessage($event->message, $level) || $this->isEmailLog($event->message)) {
            return;
        }

        $exception = ($event->context['exception'] ?? null) instanceof \Throwable ? $event->context['exception'] : null;

        $payload = new LogPayload([
            'message' => $event->message,
            'exception' => $exception instanceof \Throwable ? $this->exceptionSummary($exception) : null,
            'level' => $level,
            'context' => WireEncoder::encode($this->resolveContext($event->context)),
            'queries' => $this->formattedQueries(),
            'request' => [
                'headers' => $this->requestHeaders(),
                'body' => $this->requestBody(),
                'routeContext' => $this->applicationRouteContext(),
            ],
            'app' => [
                'php_version' => phpversion(),
                'laravel_version' => app()->version(),
                'environment' => app()->environment(),
            ],
        ]);

        if ($exception instanceof \Throwable) {
            $thrown = ['file' => $exception->getFile(), 'line' => $exception->getLine()];
            $payload->setFrame(QuerySourceResolver::appFrame([$thrown, ...$exception->getTrace()]) ?? $thrown);
            $payload->setCodeSnippet((new CodeSnippet())->fromException($exception));
        }

        $this->capture('logs', $payload, fn (): Payload => (new LaraDumps())->send($payload, withFrame: ! $exception instanceof \Throwable, queue: true));
    }

    /** Where it was thrown and the 5 latest frames, short enough to paste in a ticket. */
    private function exceptionSummary(\Throwable $exception): array
    {
        $relative = fn (string $file): string => str_replace(base_path().DIRECTORY_SEPARATOR, '', $file);

        $frames = array_map(
            fn (array $frame): string => trim(($frame['class'] ?? '').($frame['type'] ?? '').$frame['function'].'()'
                .(isset($frame['file']) ? ' '.$relative($frame['file']).':'.($frame['line'] ?? '?') : '')),
            array_slice($exception->getTrace(), 0, 5)
        );

        return [
            'class' => $exception::class,
            'file' => $relative($exception->getFile()),
            'line' => $exception->getLine(),
            'trace' => $frames,
        ];
    }

    private function shouldLogMessage(string $message, string $level): bool
    {
        // Lens alone shows every level; the per-level filter is for the desktop app.
        if (! $this->isEnabled('logs')) {
            return true;
        }

        $config = (array) Config::get('app.observers.logs', []);

        if (! isset($config[$level]) || $config[$level] !== true) {
            return false;
        }

        if ($level === 'info' && ! boolval(data_get($config, 'boost_info'))) {
            $routeName = $this->request()->route()?->getName();
            if ($routeName === 'boost.browser-logs') {
                return false;
            }
        }

        return match ($level) {
            'vendor' => str_contains($message, 'vendor'),
            'deprecated_message' => str_contains($message, 'deprecated'),
            default => true,
        };
    }

    private function isEmailLog(string $message): bool
    {
        return Str::containsAll($message, ['From:', 'To:', 'Subject:']);
    }

    private function resolveContext(?array $context): array
    {
        if (! blank($context)) {
            return $context;
        }

        if (class_exists(Context::class)) {
            return Context::all();
        }

        return [];
    }

    private function requestHeaders(): array
    {
        // Cookie, Authorization and CSRF headers never leave the app.
        $headers = Redact::apply(array_map(fn (array $header): string => implode(', ', $header), $this->request()->headers->all()))['value'];

        return is_array($headers) ? $headers : [];
    }

    private function requestBody(): ?string
    {
        $payload = $this->request()->all();

        if ($payload === []) {
            return null;
        }

        $json = json_encode(Redact::apply($payload)['value'], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);

        return str_replace('\\', '', (string) $json);
    }

    private function applicationRouteContext(): array
    {
        $route = $this->request()->route();

        if (! $route instanceof Route) {
            return [];
        }

        return array_filter([
            'controller' => $route->getActionName(),
            'routeName' => $route->getName(),
            'middleware' => implode(', ', array_map(fn (mixed $m): string => $m instanceof Closure ? 'Closure' : (is_string($m) ? $m : get_debug_type($m)), $route->gatherMiddleware())),
        ], static fn (mixed $v): bool => $v !== null && $v !== '');
    }

    private function formattedQueries(): array
    {
        return array_map(fn (array $query): array => [
            'connectionName' => $query['connectionName'],
            'time' => $query['time'],
            'sql' => $this->interpolateBindings($query['connectionName'], $query['sql'], $query['bindings']),
        ], $this->queries);
    }

    /** @param array<mixed> $bindings */
    private function interpolateBindings(string $connectionName, string $sql, array $bindings): string
    {
        return rescue(static function () use ($connectionName, $sql, $bindings): string {
            $connection = DB::connection($connectionName);

            return $connection->getQueryGrammar()->substituteBindingsIntoRawSql($sql, $connection->prepareBindings($bindings));
        }, $sql, report: false);
    }

    private function request(): Request
    {
        return app('request');
    }

    private function clearQueries(): void
    {
        $this->queries = [];
    }
}
