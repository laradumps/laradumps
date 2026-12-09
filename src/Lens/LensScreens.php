<?php

declare(strict_types=1);

namespace LaraDumps\LaraDumps\Lens;

use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class LensScreens
{
    /** @var array<string, LensScreen> */
    private static array $screens = [];

    /** @var array<string, LensScreenAdapter|\Closure(LensScreen, ?Request, ?Response): void|class-string<LensScreenAdapter>> */
    private static array $adapters = [];

    private static bool $flushed = false;

    private static bool $viewsVendor = false;

    private static ?Request $request = null;

    private static ?Response $response = null;

    public static function resetRequest(): void
    {
        self::$screens = [];
        self::$flushed = false;
        self::$viewsVendor = false;
        self::$request = null;
        self::$response = null;
    }

    public static function respond(Request $request, mixed $response): void
    {
        self::$request = $request;
        self::$response = $response instanceof Response ? $response : null;
    }

    public static function request(): ?Request
    {
        return self::$request;
    }

    public static function response(): ?Response
    {
        return self::$response;
    }

    public static function setViewsVendor(bool $on): void
    {
        self::$viewsVendor = $on;
    }

    public static function viewsVendor(): bool
    {
        return self::$viewsVendor;
    }

    public static function screen(string $id, ?string $label = null, ?string $icon = null): LensScreen
    {
        $clean = preg_replace('/[^a-zA-Z0-9_-]/', '', $id);
        $key = is_string($clean) && $clean !== '' ? $clean : 'custom';

        if (! isset(self::$screens[$key])) {
            return self::$screens[$key] = new LensScreen($key, $label ?? '', $icon);
        }

        $screen = self::$screens[$key];
        if ($label !== null && $label !== '') {
            $screen->label($label);
        }
        if ($icon !== null) {
            $screen->icon($icon);
        }

        return $screen;
    }

    /** @param LensScreenAdapter|\Closure(LensScreen, ?Request, ?Response): void|class-string<LensScreenAdapter> $adapter */
    public static function extend(string $id, LensScreenAdapter|\Closure|string $adapter): void
    {
        $clean = preg_replace('/[^a-zA-Z0-9_-]/', '', $id);
        $key = is_string($clean) && $clean !== '' ? $clean : 'custom';
        self::$adapters[$key] = $adapter;
    }

    public static function resetAdapters(): void
    {
        self::$adapters = [];
    }

    /**
     * @param  list<string>  $muted
     * @return list<array<string, mixed>>
     */
    public static function flush(string $requestId, array $muted): array
    {
        if (self::$flushed) {
            return [];
        }

        self::$flushed = true;
        foreach (self::$adapters as $id => $adapter) {
            if (! in_array('screen:'.$id, $muted, true)) {
                self::runAdapter($id, $adapter);
            }
        }

        $at = (int) round(microtime(true) * 1000);
        $payloads = [];
        foreach (self::$screens as $id => $screen) {
            if (! $screen->isEmpty() && ! in_array('screen:'.$id, $muted, true)) {
                $payloads[] = [
                    'id' => 'screen-'.$requestId.'-'.$id,
                    'type' => 'lens_screen',
                    'at' => $at,
                    'trace' => $requestId,
                    'body' => $screen->toArray(),
                ];
            }
        }

        return $payloads;
    }

    /** @param LensScreenAdapter|\Closure(LensScreen, ?Request, ?Response): void|class-string<LensScreenAdapter> $adapter */
    private static function runAdapter(string $id, LensScreenAdapter|\Closure|string $adapter): void
    {
        try {
            $screen = self::screen($id);
            LensEnvGuard::fence(static function () use ($adapter, $screen): void {
                $instance = is_string($adapter) ? app($adapter) : $adapter;
                if ($instance instanceof LensScreenAdapter) {
                    $instance->build($screen);
                } elseif ($instance instanceof \Closure) {
                    $instance($screen, self::$request, self::$response);
                }
            });
        } catch (\Throwable) {
        }
    }
}
