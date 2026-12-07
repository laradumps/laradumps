<?php

declare(strict_types=1);

namespace LaraDumps\LaraDumps\Lens;

final class LensTimeline
{
    public static function originHrtime(int $begin, ?float $startedAt, ?float $appStartAt, bool $octaneWorker): int
    {
        if ($octaneWorker) {
            return $begin;
        }

        $laravelStart = $appStartAt ?? (defined('LARAVEL_START') ? constant('LARAVEL_START') : null);
        if (is_float($laravelStart) && $startedAt !== null && $startedAt > $laravelStart) {
            return $begin - (int) round(($startedAt - $laravelStart) * 1e9);
        }

        return $begin;
    }

    public static function sinceOriginMs(?int $begin, ?int &$origin, ?float $startedAt, ?float $appStartAt, bool $octaneWorker): ?float
    {
        if ($begin === null) {
            return null;
        }

        $origin ??= self::originHrtime($begin, $startedAt, $appStartAt, $octaneWorker);

        return round(max(0, hrtime(true) - $origin) / 1e6, 2);
    }

    /**
     * @param  array<string, mixed>  $built
     * @return array<string, mixed>
     */
    public static function carryOffset(array $built, mixed $offset): array
    {
        return is_float($offset) ? $built + ['t' => $offset] : $built;
    }

    public static function serverMsSince(float $startedAt, int $startedHr, ?float $appStartAt, bool $octaneWorker, ?int $atHrtime = null): float
    {
        $now = $atHrtime ?? hrtime(true);
        $origin = self::originHrtime($startedHr, $startedAt, $appStartAt, $octaneWorker);

        return round(max(0, $now - $origin) / 1e6, 2);
    }

    /**
     * @param  array<string, int>  $marks
     * @return list<array{label: string, start: float, ms: float}>
     */
    public static function build(
        int $begin,
        int $origin,
        ?int $bootedHrtime,
        array $marks,
        int $now,
    ): array {
        $points = self::points($begin, $origin, $bootedHrtime, $marks, $now);
        $first = $points[0][1];
        $segments = [];

        for ($i = 0; $i < count($points) - 1; $i++) {
            $segments[] = [
                'label' => $points[$i][0],
                'start' => round(($points[$i][1] - $first) / 1e6, 2),
                'ms' => round(max(0, $points[$i + 1][1] - $points[$i][1]) / 1e6, 2),
            ];
        }

        return $segments;
    }

    /**
     * @param  array<string, int>  $marks
     * @return non-empty-list<array{0: string, 1: int}>
     */
    private static function points(
        int $begin,
        int $origin,
        ?int $bootedHrtime,
        array $marks,
        int $now,
    ): array {
        $points = [];

        if ($origin < $begin) {
            $points[] = ['Bootstrap', $origin];
            if ($bootedHrtime !== null && $bootedHrtime >= $origin && $bootedHrtime < $begin) {
                $points[] = ['Global middleware', $bootedHrtime];
            }
        }

        $points[] = ['Routing', $begin];
        foreach (['routed' => 'Middleware and controller', 'preparing' => 'Response', 'prepared' => 'After middleware', 'handled' => 'Sending and terminating'] as $mark => $label) {
            if (isset($marks[$mark])) {
                $points[] = [$label, $marks[$mark]];
            }
        }
        $points[] = ['', $now];

        return $points;
    }
}
