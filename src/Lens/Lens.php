<?php

declare(strict_types=1);

namespace LaraDumps\LaraDumps\Lens;

use Illuminate\Http\Request;
use LaraDumps\LaraDumpsCore\Actions\Config;
use Symfony\Component\HttpFoundation\Response;

final class Lens
{
    public const int API_VERSION = 1;

    public const string PAUSE_COOKIE = 'laradumps_lens_off';

    public const string MUTE_COOKIE = 'laradumps_lens_mute';

    public const string FLAGS_COOKIE = 'laradumps_lens_flags';

    public const string BROWSER_COOKIE = 'laradumps_lens_browser';

    public const array TABS = ['dumps', 'queries', 'livewire', 'inertia', 'logs', 'jobs', 'mail', 'brain', 'http', 'cache', 'artisan', 'auth'];

    public const int MAX_PAYLOADS = 50;

    public const int MAX_TOTAL_PAYLOADS = 300;

    public const int MAX_PAYLOADS_CAP = 1000;

    public const int MAX_TOTAL_PAYLOADS_CAP = 5000;

    private static ?string $requestId = null;

    /** @var list<array<string, mixed>> */
    private static array $payloads = [];

    private static int $dropped = 0;

    private static int $maxPerTab = self::MAX_PAYLOADS;

    private static int $maxTotal = self::MAX_TOTAL_PAYLOADS;

    /** @var array<string, int> */
    private static array $tabCounts = [];

    /** @var array<string, int> */
    private static array $overflow = [];

    private static float $overflowQueryMs = 0.0;

    /** @var array<string, array{sql: string, count: int, ms: float}> */
    private static array $overflowShapes = [];

    /** @var array<string, int> */
    private static array $marks = [];

    /** @var list<string> */
    private static array $muted = [];

    private static ?float $startedAt = null;

    private static ?int $startHrtime = null;

    private static ?int $originHrtime = null;

    private static ?int $bootedHrtime = null;

    private static ?float $appStartAt = null;

    private static bool $octaneWorker = false;

    private static ?string $pendingPage = null;

    /** @var array{browser?: string, url?: ?string, referer?: ?string, location?: ?string, navigation?: bool, gone?: list<string>} */
    private static array $pendingTab = [];

    private static ?string $pendingKind = null;

    private static ?bool $enabledCache = null;

    /** @var null|array{dumps: int, queries: int, duplicates: int, n_plus_one: int, failed: int, dropped: int, off: list<string>, counts: array<string, int>, query_ms: float, overflow: array<string, int>, overflow_query_ms: float, overflow_shapes: list<array{sql: string, count: int, ms: float}>, limit: int} */
    private static ?array $summaryCache = null;

    /** @var array<string, bool> */
    private static array $flagOverrides = [];

    /** @var array<string, array{name: string, value: mixed, simulated: bool}> */
    private static array $evaluatedFlags = [];

    private static int $overheadNs = 0;

    private static bool $tests = false;

    /** @param list<string> $muted */
    public static function begin(string $requestId, ?float $startedAt = null, ?int $startHrtime = null, array $muted = []): void
    {
        self::$requestId = $requestId;
        self::$muted = $muted;
        self::$payloads = [];
        self::$dropped = 0;
        self::$tabCounts = [];
        self::$maxPerTab = self::configuredLimit('lens.max_entries', self::MAX_PAYLOADS, self::MAX_PAYLOADS_CAP);
        self::$maxTotal = max(self::$maxPerTab, self::configuredLimit('lens.max_total_entries', self::MAX_TOTAL_PAYLOADS, self::MAX_TOTAL_PAYLOADS_CAP));
        self::$overflow = [];
        self::$overflowQueryMs = 0.0;
        self::$overflowShapes = [];
        self::$marks = [];
        self::$flagOverrides = [];
        self::$evaluatedFlags = [];
        self::$overheadNs = 0;
        self::$startedAt = $startedAt ?? microtime(true);
        self::$startHrtime = $startHrtime ?? hrtime(true);
        self::$originHrtime = null;
        self::$pendingPage = null;
        self::$pendingTab = [];
        self::$pendingKind = null;
        self::$summaryCache = null;
        LensScreens::resetRequest();
        LensEnvGuard::reset();
    }

    public static function setViewsVendor(bool $on): void
    {
        LensScreens::setViewsVendor($on);
    }

    public static function viewsVendor(): bool
    {
        return LensScreens::viewsVendor();
    }

    public static function screen(string $id, ?string $label = null, ?string $icon = null): LensScreen
    {
        return LensScreens::screen($id, $label, $icon);
    }

    /**
     * @api
     *
     * @template T
     *
     * @param  null|callable(): T  $callback
     * @return ($callback is null ? \Closure(): void : T)
     */
    public static function span(string $label, ?callable $callback = null): mixed
    {
        $start = hrtime(true);
        $caller = debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 1)[0];
        $src = isset($caller['file']) ? ['file' => $caller['file'], 'line' => $caller['line'] ?? 0] : null;
        $stop = static function () use ($label, $start, $src): void {
            self::record([
                'type' => 'lens_span',
                'body' => ['label' => $label, 'duration' => round((hrtime(true) - $start) / 1e6, 3)],
                'src' => $src,
            ]);
        };

        if ($callback === null) {
            return $stop;
        }

        try {
            return $callback();
        } finally {
            $stop();
        }
    }

    /** @param LensScreenAdapter|\Closure(LensScreen, ?Request, ?Response): void|class-string<LensScreenAdapter> $adapter */
    public static function extend(string $id, LensScreenAdapter|\Closure|string $adapter): void
    {
        LensScreens::extend($id, $adapter);
    }

    /** @api */
    public static function resetAdapters(): void
    {
        LensScreens::resetAdapters();
    }

    public static function addOverhead(int $ns): void
    {
        if ($ns > 0) {
            self::$overheadNs += $ns;
        }
    }

    public static function overheadMs(): float
    {
        return round(self::$overheadNs / 1e6, 2);
    }

    /** @return array<string, bool> */
    public static function parseFlagsCookie(mixed $raw): array
    {
        return LensSecurity::parseFlagsCookie($raw);
    }

    /** @param array<string, bool> $overrides */
    public static function setFlagOverrides(array $overrides): void
    {
        self::$flagOverrides = $overrides;
    }

    /** @return array<string, bool> */
    public static function flagOverrides(): array
    {
        return self::$flagOverrides;
    }

    /** @api */
    public static function flag(string $name, ?bool $default = null): ?bool
    {
        if (array_key_exists($name, self::$flagOverrides)) {
            $val = self::$flagOverrides[$name];
            self::recordFlag($name, $val, simulated: true);

            return $val;
        }

        self::recordFlag($name, $default, simulated: false);

        return $default;
    }

    public static function recordFlag(string $name, mixed $value, bool $simulated = false): void
    {
        if (self::$requestId === null) {
            return;
        }

        if (count(self::$evaluatedFlags) >= 100 && ! isset(self::$evaluatedFlags[$name])) {
            return;
        }

        self::$evaluatedFlags[$name] = [
            'name' => $name,
            'value' => is_scalar($value) || $value === null ? $value : get_debug_type($value),
            'simulated' => $simulated,
        ];
    }

    /** @return list<array{name: string, value: mixed, simulated: bool}> */
    public static function flags(): array
    {
        return array_values(self::$evaluatedFlags);
    }

    /**
     * @param  array<string, mixed>  $stub
     * @param  \Closure(): array<string, mixed>  $build
     */
    public static function recordDeferred(array $stub, \Closure $build): void
    {
        $stub['__build'] = $build;
        self::record($stub);
    }

    /** @param array<string, mixed> $payload */
    public static function record(array $payload): void
    {
        if (self::$requestId === null) {
            return;
        }

        $tab = self::tabOf($payload['type'] ?? null);
        if (self::$muted !== [] && in_array($tab, self::$muted, true)) {
            return;
        }

        if (self::admit($tab ?? 'other')) {
            $payload['t'] = self::sinceOriginMs();
            self::$payloads[] = $payload;
            self::$summaryCache = null;

            return;
        }

        self::recordOverflow($payload, $tab ?? 'other');
    }

    public static function overflow(string $tab, float $queryMs = 0.0, ?string $pattern = null): void
    {
        if (self::$requestId === null) {
            return;
        }

        self::$dropped++;
        self::$summaryCache = null;
        self::$overflow[$tab] = (self::$overflow[$tab] ?? 0) + 1;

        if ($tab === 'queries') {
            self::recordQueryOverflow($queryMs, $pattern);
        }
    }

    public static function markBooted(?int $atHrtime = null): void
    {
        self::$bootedHrtime = $atHrtime ?? hrtime(true);
    }

    public static function markOctane(bool $on = true): void
    {
        self::$octaneWorker = $on;
    }

    /** @api */
    public static function setAppStart(?float $startedAt = null): void
    {
        self::$appStartAt = $startedAt;
    }

    public static function serverMsSince(float $startedAt, int $startedHr, ?int $atHrtime = null): float
    {
        return LensTimeline::serverMsSince($startedAt, $startedHr, self::$appStartAt, self::$octaneWorker, $atHrtime);
    }

    public static function sinceOriginMs(): ?float
    {
        return LensTimeline::sinceOriginMs(self::$startHrtime, self::$originHrtime, self::$startedAt, self::$appStartAt, self::$octaneWorker);
    }

    public static function mark(string $phase): void
    {
        if (self::$requestId !== null) {
            self::$marks[$phase] ??= hrtime(true);
        }
    }

    public static function tabOf(mixed $type): ?string
    {
        return LensSecurity::tabOf($type);
    }

    /** @return list<string> */
    public static function mutedTabs(mixed $cookie): array
    {
        return LensSecurity::mutedTabs($cookie);
    }

    public static function full(string $tab = 'other'): bool
    {
        return count(self::$payloads) >= self::$maxTotal || (self::$tabCounts[$tab] ?? 0) >= self::$maxPerTab;
    }

    /** @api */
    public static function maxEntries(): int
    {
        return self::$maxPerTab;
    }

    /** @return array{dumps: int, queries: int, duplicates: int, n_plus_one: int, failed: int, dropped: int, off: list<string>, counts: array<string, int>, query_ms: float, overflow: array<string, int>, overflow_query_ms: float, overflow_shapes: list<array{sql: string, count: int, ms: float}>, limit: int} */
    public static function summary(): array
    {
        if (self::$requestId !== null) {
            $screenPayloads = LensScreens::flush(self::$requestId, self::$muted);
            if ($screenPayloads !== []) {
                array_push(self::$payloads, ...$screenPayloads);
                self::$summaryCache = null;
            }
        }

        if (self::$summaryCache !== null) {
            return self::$summaryCache;
        }

        return self::$summaryCache = LensSummary::build(
            self::$payloads,
            self::$dropped,
            self::$overflow,
            self::$overflowQueryMs,
            self::$overflowShapes,
            self::$maxPerTab,
        );
    }

    /** @param  array{browser?: string, url?: ?string, referer?: ?string, location?: ?string, navigation?: bool, gone?: list<string>}  $tab */
    public static function pending(?string $page, array $tab = [], string $kind = 'ajax'): void
    {
        self::$pendingPage = $page;
        self::$pendingTab = $tab;
        self::$pendingKind = $kind;
    }

    /**
     * @return null|array{
     *     id: string,
     *     payloads: list<array<string, mixed>>,
     *     dropped: int,
     *     summary: array<string, mixed>,
     *     timeline: list<array{label: string, start: float, ms: float}>,
     *     duration_ms: float,
     *     started_at: float,
     *     start_hrtime: int,
     *     page: ?string,
     *     tab: array{browser?: string, url?: ?string, referer?: ?string, location?: ?string, navigation?: bool, gone?: list<string>},
     *     kind: string
     * }
     */
    public static function end(): ?array
    {
        if (self::$requestId === null) {
            return null;
        }

        $summary = self::summary();
        $now = hrtime(true);
        $begin = self::$startHrtime ?? $now;

        $origin = LensTimeline::originHrtime($begin, self::$startedAt, self::$appStartAt, self::$octaneWorker);

        $record = [
            'id' => self::$requestId,
            'payloads' => self::materializePayloads(),
            'dropped' => self::$dropped,
            'summary' => $summary,
            'timeline' => LensTimeline::build($begin, $origin, self::$bootedHrtime, self::$marks, $now),
            'duration_ms' => round(max(0, $now - $origin) / 1e6, 2),
            'started_at' => self::$startedAt ?? microtime(true),
            'start_hrtime' => self::$startHrtime ?? $now,
            'page' => self::$pendingPage,
            'tab' => self::$pendingTab,
            'kind' => self::$pendingKind ?? 'ajax',
        ];

        self::discard();

        return $record;
    }

    public static function discard(): void
    {
        self::$requestId = null;
        self::$payloads = [];
        self::$tabCounts = [];
        self::$flagOverrides = [];
        self::$evaluatedFlags = [];
        self::$muted = [];
        self::$dropped = 0;
        self::$overflow = [];
        self::$overflowQueryMs = 0.0;
        self::$overflowShapes = [];
        self::$marks = [];
        self::$startedAt = null;
        self::$startHrtime = null;
        self::$originHrtime = null;
        self::$pendingPage = null;
        self::$pendingTab = [];
        self::$pendingKind = null;
        self::$summaryCache = null;
        LensScreens::resetRequest();
        LensEnvGuard::reset();
    }

    public static function recording(): bool
    {
        return self::$requestId !== null;
    }

    public static function requestId(): ?string
    {
        return self::$requestId;
    }

    /** @return list<string> */
    public static function mutedTabsList(): array
    {
        return self::$muted;
    }

    public static function recordsTab(string $tab): bool
    {
        return self::$requestId !== null && ! in_array($tab, self::$muted, true);
    }

    public static function recordTests(bool $on = true): void
    {
        self::$tests = $on;
    }

    public static function recordsTests(): bool
    {
        return self::$tests;
    }

    public static function enabledForWorker(): bool
    {
        return config('app.debug') === true
            && Config::get('lens.enabled', true) !== false;
    }

    public static function enabled(): bool
    {
        if (self::$enabledCache !== null) {
            return self::$enabledCache;
        }

        $app = app();

        return self::$enabledCache = config('app.debug') === true
            && ! $app->runningInConsole()
            && ! $app->runningUnitTests()
            && Config::get('lens.enabled', true) !== false;
    }

    public static function token(string $page, mixed $browser): ?string
    {
        return LensSecurity::token($page, $browser);
    }

    /** @api */
    public static function resetEnabledCache(): void
    {
        self::$enabledCache = null;
    }

    public static function ignoredPath(string $path): bool
    {
        return LensSecurity::ignoredPath($path);
    }

    public static function allowedRequest(object $request): bool
    {
        return LensSecurity::allowedRequest($request);
    }

    public static function assetHash(string $file): string
    {
        return LensSecurity::assetHash($file);
    }

    private static function configuredLimit(string $key, int $default, int $cap): int
    {
        $value = Config::get($key, $default);

        return is_numeric($value) ? max(1, min($cap, (int) $value)) : $default;
    }

    private static function admit(string $tab): bool
    {
        if (self::full($tab)) {
            return false;
        }

        self::$tabCounts[$tab] = (self::$tabCounts[$tab] ?? 0) + 1;

        return true;
    }

    /** @param array<string, mixed> $payload */
    private static function recordOverflow(array $payload, string $tab): void
    {
        $body = is_array($payload['body'] ?? null) ? $payload['body'] : [];
        if (isset($body['transaction'])) {
            return;
        }

        $time = is_array($body['query'] ?? null) ? ($body['query']['time'] ?? 0) : 0;
        self::overflow($tab, is_numeric($time) ? (float) $time : 0.0);
    }

    private static function recordQueryOverflow(float $queryMs, ?string $pattern): void
    {
        self::$overflowQueryMs += $queryMs;
        self::addOverflowShape($queryMs, $pattern);
    }

    private static function addOverflowShape(float $queryMs, ?string $pattern): void
    {
        if ($pattern === null) {
            return;
        }

        $normalized = LensBaselines::normalize($pattern);
        if (! isset(self::$overflowShapes[$normalized]) && count(self::$overflowShapes) >= 200) {
            return;
        }

        self::$overflowShapes[$normalized] ??= ['sql' => $normalized, 'count' => 0, 'ms' => 0.0];
        self::$overflowShapes[$normalized]['count']++;
        self::$overflowShapes[$normalized]['ms'] = round(self::$overflowShapes[$normalized]['ms'] + $queryMs, 2);
    }

    /** @return list<array<string, mixed>> */
    private static function materializePayloads(): array
    {
        $payloads = [];
        foreach (self::$payloads as $item) {
            $payloads[] = isset($item['__build']) && $item['__build'] instanceof \Closure
                ? LensTimeline::carryOffset(($item['__build'])(), $item['t'] ?? null)
                : $item;
        }

        return $payloads;
    }

    /** @api */
    public static function plugin(LensPlugin $plugin): void
    {
        LensPlugins::register($plugin);
    }

    /**
     * @api
     *
     * @return array<string, LensPlugin>
     */
    public static function plugins(): array
    {
        return LensPlugins::all();
    }
}
