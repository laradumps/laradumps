<?php

namespace LaraDumps\LaraDumps\Observers;

use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Database\Events\{ConnectionEvent, QueryExecuted, TransactionBeginning, TransactionCommitted, TransactionRolledBack};
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\{Context, DB, Event};
use Illuminate\View\ViewException;
use LaraDumps\LaraDumps\Actions\PatternMatcher;
use LaraDumps\LaraDumps\LaraDumps;
use LaraDumps\LaraDumps\Lens\{Lens, LensDebugTools};
use LaraDumps\LaraDumps\Payloads\QueriesPayload;
use LaraDumps\LaraDumps\Support\JobContext;
use LaraDumps\LaraDumpsCore\Actions\Config;
use LaraDumps\LaraDumpsCore\Dispatcher\Capture;
use Throwable;

class QueryObserver extends BaseObserver
{
    protected bool $lensOnly = false;

    private const int BACKTRACE_LIMIT = 50;

    private ?QueryRequestContext $requestContext = null;

    private ?string $basePath = null;

    public function register(): void
    {
        Event::listen(QueryExecuted::class, $this->timed(fn (QueryExecuted $query) => $this->handle($query)));

        Event::listen(
            [TransactionBeginning::class, TransactionCommitted::class, TransactionRolledBack::class],
            fn (ConnectionEvent $event) => $this->handleTransaction($event)
        );

        $this->listenForFailedQueries();
    }

    private function listenForFailedQueries(): void
    {
        try {
            $handler = app(ExceptionHandler::class);

            $handler->reportable(function (QueryException $exception): void {
                $this->handleFailed($exception);
            });

            $handler->reportable(function (ViewException $exception): void {
                if ($exception->getPrevious() instanceof QueryException) {
                    $this->handleFailed($exception->getPrevious());
                }
            });
        } catch (Throwable) {
        }
    }

    public function shouldObserve(string $key): bool
    {
        return $this->isEnabled($key) || (Lens::recording() && $this->lensWants($key));
    }

    /** @api */
    public function enable(?string $label = ''): void
    {
        $this->label = $label;
        DB::enableQueryLog();
        $this->enabled = true;
    }

    /** @api */
    public function disable(): void
    {
        DB::disableQueryLog();
        $this->enabled = false;
    }

    private function handle(QueryExecuted $query): void
    {
        if (! $this->shouldObserve('queries') || $this->isExplainQuery($query->sql)) {
            return;
        }

        try {
            $ctx = $this->requestContext();
            if ($this->skipped((float) $query->time, $query->sql, $ctx)) {
                return;
            }

            $sql = $query->connection->getQueryGrammar()->substituteBindingsIntoRawSql($query->sql, $query->bindings);

            if ($ctx['sql_patterns'] !== [] && PatternMatcher::any($ctx['sql_patterns'], $sql, false)) {
                return;
            }

            $backtrace = debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, self::BACKTRACE_LIMIT);
            $source = $this->resolveSource($backtrace) ?? $this->countDebugToolQuery($backtrace, (float) $query->time);
            if ($source === null) {
                return;
            }

            [$frame, $trace] = $source;
            $connectionName = $query->connectionName;
            $database = $query->connection->getDatabaseName();
            $driver = $query->connection->getDriverName();
            $queryData = [
                'sql' => $sql,
                'pattern' => $query->sql,
                'bindings' => $query->bindings,
                'time' => $query->time,
                'connectionName' => $connectionName,
                'readWriteType' => get_object_vars($query)['readWriteType'] ?? null,
                'eloquent' => QueryOrigin::eloquent($backtrace),
                'site' => QueryCallSite::of($backtrace),
            ];

            if (! $this->isEnabled('queries') && Capture::onlySink('lens')) {
                $this->recordToLens($connectionName, $database, $driver, $queryData, $trace, $ctx, $frame);

                return;
            }

            $queries = $this->buildQueryPayload($connectionName, $database, $driver, $queryData, $trace, $ctx) + ['explain_nodes' => []];

            $this->sendPayload($this->payload($queries, $frame));
        } catch (Throwable) {
        }
    }

    /**
     * @param  array<string, mixed>  $queryData
     * @param  list<array{file: string, line: int}>  $trace
     * @param  array{origin: string, argv: mixed, uri: string, method: string, kind: ?string, ignored: bool, sql_patterns: list<string>}  $ctx
     * @param  null|array{file: string, line: int}  $frame
     */
    private function recordToLens(
        ?string $connectionName,
        ?string $database,
        string $driver,
        array $queryData,
        array $trace,
        array $ctx,
        ?array $frame,
    ): void {
        $item = [
            'id' => bin2hex(random_bytes(8)),
            'type' => 'queries',
            'at' => (int) round(microtime(true) * 1000),
            'body' => $this->buildQueryPayload($connectionName, $database, $driver, $queryData, $trace, $ctx) + ['explain_nodes' => []],
            'ui' => ['screen' => 'queries'],
        ];

        if ($frame !== null) {
            $this->basePath ??= appBasePath().DIRECTORY_SEPARATOR;
            $item['src'] = ['file' => str_replace($this->basePath, '', $frame['file']), 'line' => $frame['line']];
        }

        $job = JobContext::current();
        if ($job !== null) {
            $item['job'] = $job;
        }

        $context = Config::get('extra.context', true) === true ? Context::all() : [];
        if ($context !== []) {
            $item['ctx'] = $context;
        }

        Lens::record($item);
    }

    private function handleTransaction(ConnectionEvent $event): void
    {
        if (! $this->shouldObserve('queries')) {
            return;
        }

        try {
            if ($this->skipped()) {
                return;
            }

            [$verb, $color] = match (true) {
                $event instanceof TransactionBeginning => ['begin', 'blue'],
                $event instanceof TransactionCommitted => ['commit', 'blue'],
                default => ['rollback', 'orange'],
            };

            $source = $this->resolveSource(debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, self::BACKTRACE_LIMIT));
            if ($source === null) {
                return;
            }

            [$frame, $trace] = $source;

            $queries = $this->buildQueryPayload($event->connectionName, $event->connection->getDatabaseName(), $event->connection->getDriverName(), [
                'sql' => $verb === 'begin' ? 'begin transaction' : $verb,
                'bindings' => [],
                'time' => null,
                'connectionName' => $event->connectionName,
            ], $trace) + ['transaction' => $verb];

            $payload = $this->payload($queries, $frame);
            $payload->fold(label: 'transaction', color: $color);

            $this->sendPayload($payload);
        } catch (Throwable) {
        }
    }

    public function handleFailed(QueryException $exception): void
    {
        if (! $this->shouldObserve('queries')) {
            return;
        }

        try {
            if ($this->skipped(0.0)) {
                return;
            }

            $connection = DB::connection($exception->getConnectionName());
            $sql = $connection->getQueryGrammar()->substituteBindingsIntoRawSql($exception->getSql(), $exception->getBindings());
            $previous = $exception->getPrevious();
            $reason = $previous instanceof Throwable && $previous->getMessage() !== '' ? $previous->getMessage() : $exception->getMessage();

            $source = $this->resolveSource($exception->getTrace());
            if ($source === null) {
                return;
            }

            [$frame, $trace] = $source;

            $queries = $this->buildQueryPayload($exception->getConnectionName(), $connection->getDatabaseName(), $connection->getDriverName(), [
                'sql' => $sql,
                'pattern' => $exception->getSql(),
                'bindings' => $exception->getBindings(),
                'time' => null,
                'connectionName' => $exception->getConnectionName(),
                'site' => QueryCallSite::of($exception->getTrace()),
            ], $trace) + ['failed' => true, 'error' => mb_strimwidth($reason, 0, 500, '...')];

            $payload = $this->payload($queries, $frame);
            $payload->fold(label: 'failed', color: 'red');

            $this->sendPayload($payload);
        } catch (Throwable) {
        }
    }

    /** @param  null|array{origin: string, argv: mixed, uri: string, method: string, kind: ?string, ignored: bool, sql_patterns: list<string>}  $ctx */
    private function skipped(?float $queryMs = null, ?string $pattern = null, ?array $ctx = null): bool
    {
        if (($ctx ?? $this->requestContext())['ignored']) {
            return true;
        }

        if (! $this->isEnabled('queries') && Lens::full('queries')) {
            if ($queryMs !== null) {
                Lens::overflow('queries', $queryMs, $pattern);
            }

            return true;
        }

        return false;
    }

    /** @param array<int, array<string, mixed>> $backtrace */
    private function countDebugToolQuery(array $backtrace, float $ms): null
    {
        $tool = DebugToolFrames::first($backtrace);
        if ($tool !== null) {
            LensDebugTools::query($tool, $ms);
        }

        return null;
    }

    private function isExplainQuery(string $sql): bool
    {
        return str_starts_with(strtolower(ltrim($sql)), 'explain ');
    }

    /**
     * @param  array<string, mixed>  $queries
     * @param  null|array{file: string, line: int}  $frame
     */
    private function payload(array $queries, ?array $frame): QueriesPayload
    {
        $payload = new QueriesPayload($queries);

        if ($frame !== null) {
            $payload->setFrame($frame);
        }

        return $payload;
    }

    /**
     * @param  array<int, array<string, mixed>>  $frames
     * @return null|array{0: null|array{file: string, line: int}, 1: list<array{file: string, line: int}>}
     */
    public function resolveSource(array $frames): ?array
    {
        return QuerySourceResolver::resolve($frames);
    }

    private function sendPayload(QueriesPayload $payload): void
    {
        $this->capture('queries', $payload, function () use ($payload): void {
            $dumper = new LaraDumps();
            $dumper->send($payload, withFrame: false, queue: true);

            if ($this->label !== null && $this->label !== '') {
                $dumper->label($this->label);
            }
        });
    }

    /**
     * @param  array<string, mixed>  $query
     * @param  list<array{file: string, line: int}>  $trace
     * @param  null|array{origin: string, argv: mixed, uri: string, method: string, kind: ?string, ignored: bool, sql_patterns: list<string>}  $ctx
     * @return array<string, mixed>
     */
    private function buildQueryPayload(?string $connectionName, ?string $database, string $driver, array $query, array $trace, ?array $ctx = null): array
    {
        $request = $ctx ?? $this->requestContext();

        return [
            'time' => $query['time'],
            'database' => $database,
            'driver' => $driver,
            'connectionName' => $connectionName,
            'query' => $query,
            'trace' => $trace,
            'uri' => $request['uri'],
            'method' => $request['method'],
            'kind' => $request['kind'],
            'origin' => $request['origin'],
            'argv' => $request['argv'],
        ];
    }

    /** @return array{origin: string, argv: mixed, uri: string, method: string, kind: ?string, ignored: bool, sql_patterns: list<string>} */
    private function requestContext(): array
    {
        $this->requestContext ??= new QueryRequestContext();

        return $this->requestContext->resolve();
    }
}
