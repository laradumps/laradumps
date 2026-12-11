<?php

declare(strict_types=1);

namespace LaraDumps\LaraDumps\Lens;

use LaraDumps\LaraDumpsCore\Actions\Config;

final class LensSummary
{
    /**
     * @param  list<array<string, mixed>>  $payloads
     * @param  array<string, int>  $overflow
     * @param  array<string, array{sql: string, count: int, ms: float}>  $overflowShapes
     * @return array{dumps: int, queries: int, duplicates: int, n_plus_one: int, failed: int, dropped: int, off: list<string>, counts: array<string, int>, query_ms: float, overflow: array<string, int>, overflow_query_ms: float, overflow_shapes: list<array{sql: string, count: int, ms: float}>, limit: int}
     */
    public static function build(
        array $payloads,
        int $dropped,
        array $overflow,
        float $overflowQueryMs,
        array $overflowShapes,
        int $limit,
    ): array {
        $state = [
            'dumps' => 0,
            'queries' => 0,
            'failed' => 0,
            'queryMs' => 0.0,
            'counts' => [],
            'runs' => [],
            'shapes' => [],
            'httpCalls' => [],
        ];

        foreach ($payloads as $payload) {
            self::accumulatePayload($payload, $state);
        }

        $off = Config::observer('dump') ? [] : ['dumps'];

        return [
            'dumps' => $state['dumps'],
            'queries' => $state['queries'],
            'duplicates' => array_sum(array_filter($state['runs'], fn (int $count): bool => $count > 1)),
            'n_plus_one' => count(array_filter($state['shapes'], fn (array $sqls): bool => count($sqls) > 1)),
            'failed' => $state['failed'],
            'dropped' => $dropped,
            'off' => $off,
            'counts' => $state['counts'],
            'query_ms' => round($state['queryMs'], 2),
            'overflow' => $overflow,
            'overflow_query_ms' => round($overflowQueryMs, 2),
            'overflow_shapes' => array_values($overflowShapes),
            'limit' => $limit,
        ];
    }

    /**
     * @param  array<string, mixed>  $payload
     * @param  array{dumps: int, queries: int, failed: int, queryMs: float, counts: array<string, int>, runs: array<string, int>, shapes: array<string, array<string, true>>, httpCalls: array<string, true>}  $state
     */
    private static function accumulatePayload(array $payload, array &$state): void
    {
        $type = is_string($payload['type'] ?? null) ? $payload['type'] : '';
        $body = is_array($payload['body'] ?? null) ? $payload['body'] : [];

        if ($type === 'lens_screen') {
            self::recordScreenCount($body, $state['counts']);

            return;
        }

        self::incrementTabCount($type, $body, $state);

        if ($type === 'queries' && ! isset($body['transaction'])) {
            self::recordQueryStats($payload, $body, $state);
        } elseif ($type !== 'queries' && Lens::tabOf($type) === 'dumps') {
            $state['dumps']++;
        }
    }

    /**
     * @param  array<mixed>  $body
     * @param  array<string, int>  $counts
     */
    private static function recordScreenCount(array $body, array &$counts): void
    {
        $screenId = is_string($body['id'] ?? null) ? $body['id'] : '';
        if ($screenId !== '') {
            $rawCount = $body['count'] ?? 1;
            $counts['screen:'.$screenId] = is_numeric($rawCount) ? (int) $rawCount : 1;
        }
    }

    /**
     * @param  array<mixed>  $body
     * @param  array{dumps: int, queries: int, failed: int, queryMs: float, counts: array<string, int>, runs: array<string, int>, shapes: array<string, array<string, true>>, httpCalls: array<string, true>}  $state
     */
    private static function incrementTabCount(string $type, array $body, array &$state): void
    {
        $tab = Lens::tabOf($type);

        if ($tab === 'http') {
            self::incrementHttpTab($body, $state);

            return;
        }

        if ($tab !== null && ($tab !== 'queries' || ! isset($body['transaction']))) {
            $state['counts'][$tab] = ($state['counts'][$tab] ?? 0) + 1;
        }
    }

    /**
     * @param  array<mixed>  $body
     * @param  array{dumps: int, queries: int, failed: int, queryMs: float, counts: array<string, int>, runs: array<string, int>, shapes: array<string, array<string, true>>, httpCalls: array<string, true>}  $state
     */
    private static function incrementHttpTab(array $body, array &$state): void
    {
        $callId = is_string($body['call_id'] ?? null) ? $body['call_id'] : null;
        $first = $callId !== null ? ! isset($state['httpCalls'][$callId]) : ($body['phase'] ?? 'request') !== 'response';

        if ($callId !== null) {
            $state['httpCalls'][$callId] = true;
        }

        if ($first) {
            $state['counts']['http'] = ($state['counts']['http'] ?? 0) + 1;
        }
    }

    /**
     * @param  array<string, mixed>  $payload
     * @param  array<mixed>  $body
     * @param  array{dumps: int, queries: int, failed: int, queryMs: float, counts: array<string, int>, runs: array<string, int>, shapes: array<string, array<string, true>>, httpCalls: array<string, true>}  $state
     */
    private static function recordQueryStats(array $payload, array $body, array &$state): void
    {
        $query = is_array($body['query'] ?? null) ? $body['query'] : [];
        $time = $query['time'] ?? 0;

        $state['queries']++;
        $state['queryMs'] += is_numeric($time) ? (float) $time : 0.0;
        if (($body['failed'] ?? false) === true) {
            $state['failed']++;
        }

        $sql = $query['sql'] ?? null;
        if (! is_string($sql) || $sql === '') {
            return;
        }

        $connection = is_string($body['connectionName'] ?? null) ? $body['connectionName'] : '';
        $state['runs'][$connection."\0".$sql] = ($state['runs'][$connection."\0".$sql] ?? 0) + 1;

        if (is_string($query['pattern'] ?? null)) {
            $src = self::callSiteKey($query, $payload['src'] ?? null);
            $state['shapes'][$connection."\0".$query['pattern']."\0".$src][$sql] = true;
        }
    }

    /** @param array<mixed> $query */
    private static function callSiteKey(array $query, mixed $src): string
    {
        return is_string($query['site'] ?? null) && $query['site'] !== '' ? $query['site'] : self::formatSourceKey($src);
    }

    private static function formatSourceKey(mixed $src): string
    {
        if (! is_array($src)) {
            return '';
        }

        $file = is_string($src['file'] ?? null) ? $src['file'] : '';
        $line = is_int($src['line'] ?? null) || is_string($src['line'] ?? null) ? (string) $src['line'] : '';

        return $file.':'.$line;
    }
}
