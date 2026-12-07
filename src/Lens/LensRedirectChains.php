<?php

declare(strict_types=1);

namespace LaraDumps\LaraDumps\Lens;

final class LensRedirectChains
{
    /**
     * @param  array<mixed>  $held
     * @return list<array{from: string, to: string, referer: ?string, at: float, line: string}>
     */
    public static function fresh(array $held, int $seconds): array
    {
        $cutoff = microtime(true) - $seconds;
        $fresh = [];
        foreach ($held as $entry) {
            $hop = is_array($entry) ? self::hop($entry) : null;
            if ($hop !== null && $hop['at'] >= $cutoff) {
                $fresh[] = $hop;
            }
        }

        return $fresh;
    }

    /**
     * @param  list<array{from: string, to: string, referer: ?string, at: float, line: string}>  $held
     * @return list<int>
     */
    public static function pick(array $held, string $url, float $landed, ?string $left): array
    {
        for ($i = count($held) - 1; $i >= 0; $i--) {
            $hop = $held[$i];
            if ($hop['to'] !== $url || $hop['at'] > $landed + 1 || $landed - $hop['at'] > LensStore::REDIRECT_CARRY_SECONDS) {
                continue;
            }

            $chain = self::walk($held, $i, $left, [$i => true]);
            if ($chain !== null) {
                return $chain;
            }
        }

        return [];
    }

    /**
     * @param  list<array{from: string, to: string, referer: ?string, at: float, line: string}>  $held
     * @param  array<int, true>  $used
     * @return null|list<int>
     */
    private static function walk(array $held, int $index, ?string $left, array $used): ?array
    {
        $hop = $held[$index];

        if (count($used) < LensStore::REDIRECT_CARRY_MAX) {
            foreach (self::before($held, $hop, $used) as $previous) {
                $chain = self::walk($held, $previous, $left, $used + [$previous => true]);
                if ($chain !== null) {
                    return [...$chain, $index];
                }
            }
        }

        return $left === null || $hop['from'] === $left || $hop['referer'] === $left ? [$index] : null;
    }

    /**
     * @param  list<array{from: string, to: string, referer: ?string, at: float, line: string}>  $held
     * @param  array{from: string, to: string, referer: ?string, at: float, line: string}  $hop
     * @param  array<int, true>  $used
     * @return list<int>
     */
    private static function before(array $held, array $hop, array $used): array
    {
        $found = [];
        for ($j = count($held) - 1; $j >= 0; $j--) {
            $candidate = $held[$j];
            if (! isset($used[$j]) && $candidate['to'] === $hop['from'] && $candidate['at'] <= $hop['at'] && $hop['at'] - $candidate['at'] <= LensStore::REDIRECT_CARRY_SECONDS) {
                $found[] = $j;
            }
        }

        return $found;
    }

    /**
     * @param  array<mixed>  $entry
     * @return null|array{from: string, to: string, referer: ?string, at: float, line: string}
     */
    private static function hop(array $entry): ?array
    {
        $from = $entry['from'] ?? null;
        $to = $entry['to'] ?? null;
        $line = $entry['line'] ?? null;
        $at = $entry['at'] ?? null;
        $referer = $entry['referer'] ?? null;
        if (! is_string($from) || ! is_string($to) || ! is_string($line) || ! is_numeric($at)) {
            return null;
        }

        return ['from' => $from, 'to' => $to, 'referer' => is_string($referer) ? $referer : null, 'at' => (float) $at, 'line' => $line];
    }
}
