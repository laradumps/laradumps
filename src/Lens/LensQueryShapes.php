<?php

declare(strict_types=1);

namespace LaraDumps\LaraDumps\Lens;

final class LensQueryShapes
{
    public static function normalize(string $sql): string
    {
        $sql = (string) preg_replace("/'(?:[^'\\\\]|\\\\.|'')*'/", '?', $sql);
        $sql = (string) preg_replace('/(?<![\w`."$:])-?\d+(?:\.\d+)?(?![\w`"])/', '?', $sql);
        $sql = (string) preg_replace('/\(\s*\?(?:\s*,\s*\?)*\s*\)/', '(?)', $sql);

        return (string) preg_replace('/\(\?\)(?:\s*,\s*\(\?\))+/', '(?)', $sql);
    }

    /**
     * @param  array<mixed>  $payloads
     * @return array<string, float>
     */
    public static function slowest(array $payloads): array
    {
        $slowest = [];

        foreach ($payloads as $payload) {
            $query = is_array($payload) && ($payload['type'] ?? null) === 'queries' && is_array($payload['body'] ?? null) && is_array($payload['body']['query'] ?? null)
                ? $payload['body']['query']
                : null;
            if ($query === null || ! is_string($query['pattern'] ?? null)) {
                continue;
            }

            $shape = self::normalize($query['pattern']);
            $slowest[$shape] = max($slowest[$shape] ?? 0.0, LensInspector::number($query['time'] ?? 0));
        }

        return $slowest;
    }

    /** @param array{sql: string, count: int, ms: float, n_plus_one: bool, file: ?string, line: ?int, payload: ?string} $shape */
    public static function flags(array $shape, float $slowestMs, float $slowQueryMs): string
    {
        $flags = '';

        if ($shape['n_plus_one']) {
            $flags .= '  N+1';
        } elseif ($shape['count'] > 1 && $shape['file'] !== null) {
            $flags .= '  DUPLICATE';
        }

        return $slowestMs >= $slowQueryMs ? $flags.'  SLOW' : $flags;
    }

    /**
     * @param  array<int, mixed>  $payloads
     * @param  array<int, mixed>  $overflow
     * @return list<array{sql: string, count: int, ms: float, n_plus_one: bool, file: ?string, line: ?int, payload: ?string}>
     */
    public static function collect(array $payloads, array $overflow = []): array
    {
        $shapes = [];
        $values = [];

        foreach ($payloads as $payload) {
            self::accumulatePayloadShape($payload, $shapes, $values);
        }

        foreach ($shapes as $pattern => $shape) {
            $shapes[$pattern]['n_plus_one'] = array_filter($values[$pattern] ?? [], fn (array $sqls): bool => count($sqls) > 1) !== [];
        }

        foreach ($overflow as $extra) {
            self::accumulateOverflowShape($extra, $shapes);
        }

        return array_values($shapes);
    }

    /**
     * @param  array<string, array{sql: string, count: int, ms: float, n_plus_one: bool, file: ?string, line: ?int, payload: ?string}>  $shapes
     * @param  array<string, array<string, array<string, bool>>>  $values
     */
    private static function accumulatePayloadShape(mixed $payload, array &$shapes, array &$values): void
    {
        if (! is_array($payload) || ($payload['type'] ?? null) !== 'queries' || ! is_array($payload['body'] ?? null) || isset($payload['body']['transaction'])) {
            return;
        }

        $query = is_array($payload['body']['query'] ?? null) ? $payload['body']['query'] : [];
        $rawPattern = $query['pattern'] ?? null;
        if (! is_string($rawPattern) || $rawPattern === '') {
            return;
        }

        $pattern = self::normalize($rawPattern);
        $shapes[$pattern] ??= self::emptyShape($pattern, $payload);
        $shapes[$pattern]['count']++;
        $shapes[$pattern]['ms'] = round($shapes[$pattern]['ms'] + LensInspector::number($query['time'] ?? 0), 2);
        $site = is_string($query['site'] ?? null) && $query['site'] !== '' ? $query['site'] : self::sourceKey($payload);
        $values[$pattern][$site][is_string($query['sql'] ?? null) ? $query['sql'] : ''] = true;
    }

    /** @param array<mixed> $payload */
    private static function sourceKey(array $payload): string
    {
        $src = is_array($payload['src'] ?? null) ? $payload['src'] : [];

        return (is_string($src['file'] ?? null) ? $src['file'] : '').':'.(is_int($src['line'] ?? null) ? $src['line'] : '');
    }

    /**
     * @param  array<mixed>  $payload
     * @return array{sql: string, count: int, ms: float, n_plus_one: bool, file: ?string, line: ?int, payload: ?string}
     */
    private static function emptyShape(string $pattern, array $payload): array
    {
        $src = is_array($payload['src'] ?? null) ? $payload['src'] : [];

        return [
            'sql' => $pattern,
            'count' => 0,
            'ms' => 0.0,
            'n_plus_one' => false,
            'file' => is_string($src['file'] ?? null) ? $src['file'] : null,
            'line' => is_int($src['line'] ?? null) ? $src['line'] : null,
            'payload' => is_string($payload['id'] ?? null) ? $payload['id'] : null,
        ];
    }

    /**
     * @param  array<string, array{sql: string, count: int, ms: float, n_plus_one: bool, file: ?string, line: ?int, payload: ?string}>  $shapes
     */
    private static function accumulateOverflowShape(mixed $extra, array &$shapes): void
    {
        if (! is_array($extra) || ! is_string($extra['sql'] ?? null)) {
            return;
        }

        $sql = $extra['sql'];
        $shapes[$sql] ??= ['sql' => $sql, 'count' => 0, 'ms' => 0.0, 'n_plus_one' => false, 'file' => null, 'line' => null, 'payload' => null];
        $shapes[$sql]['count'] += (int) LensInspector::number($extra['count'] ?? 0);
        $shapes[$sql]['ms'] = round($shapes[$sql]['ms'] + LensInspector::number($extra['ms'] ?? 0), 2);
    }
}
