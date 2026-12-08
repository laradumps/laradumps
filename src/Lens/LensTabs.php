<?php

declare(strict_types=1);

namespace LaraDumps\LaraDumps\Lens;

use Illuminate\Http\Request;

final class LensTabs
{
    public const int MAX_PAGES = 20;

    public const int MAX_REDIRECTS = 20;

    public const string GONE_COOKIE = 'laradumps_lens_gone';

    public static function target(Request $request, ?string $url): ?string
    {
        if ($url === null || $url === '') {
            return null;
        }

        $parts = parse_url($url);
        if (! is_array($parts)) {
            return null;
        }

        if (isset($parts['host']) && strcasecmp($parts['host'], $request->getHost()) !== 0) {
            return null;
        }

        $path = '/'.ltrim($parts['path'] ?? '/', '/');
        $query = Request::normalizeQueryString($parts['query'] ?? null);

        return $query === '' ? $path : $path.'?'.$query;
    }

    public static function requestTarget(Request $request): string
    {
        return (string) self::target($request, $request->getRequestUri());
    }

    public static function isNavigation(Request $request): bool
    {
        $mode = $request->headers->get('Sec-Fetch-Mode');
        if ($mode !== null) {
            return $mode === 'navigate';
        }

        return ! $request->isXmlHttpRequest() && str_contains((string) $request->headers->get('Accept'), 'text/html');
    }

    public static function rememberPage(string $browser, string $page, ?string $url, ?float $landedAt = null): void
    {
        if ($url === null) {
            return;
        }

        $file = self::file('browser', $browser);
        $current = self::read($file)[$page] ?? null;
        if (is_array($current) && ($current['url'] ?? null) === $url) {
            return;
        }

        self::mutate($file, static function (array $pages) use ($page, $url, $landedAt): array {
            $cutoff = microtime(true) - LensStore::TTL_SECONDS;
            $pages = array_filter($pages, static fn (mixed $entry): bool => is_array($entry) && ($entry['at'] ?? 0) >= $cutoff);
            $previous = is_array($pages[$page] ?? null) ? $pages[$page] : [];
            unset($pages[$page]);
            $pages[$page] = ['url' => $url, 'at' => microtime(true), 'landed' => $landedAt ?? ($previous['landed'] ?? null), 'adopted' => $previous['adopted'] ?? false];

            return array_slice($pages, -self::MAX_PAGES, null, true);
        });
    }

    /** @return list<string> */
    public static function gone(Request $request): array
    {
        $read = $request->attributes->get(self::GONE_COOKIE);
        if (is_array($read)) {
            return array_values(array_filter($read, is_string(...)));
        }

        $value = $request->cookies->get(self::GONE_COOKIE);

        return is_string($value) ? array_values(array_filter(explode(',', $value), static fn (string $page): bool => preg_match('/^[a-f0-9]{32}$/', $page) === 1)) : [];
    }

    /** @param  list<string>  $gone */
    public static function pageFor(string $browser, ?string $url, array $gone = []): ?string
    {
        if ($url === null) {
            return null;
        }

        $cutoff = microtime(true) - LensStore::TTL_SECONDS;
        $matches = [];
        foreach (self::read(self::file('browser', $browser)) as $page => $entry) {
            if (is_array($entry) && ($entry['url'] ?? null) === $url && ($entry['at'] ?? 0) >= $cutoff && ! in_array((string) $page, $gone, true)) {
                $matches[] = (string) $page;
            }
        }

        return count($matches) === 1 ? $matches[0] : null;
    }

    /** @param  array{from: string, to: string, referer: ?string, at: float}  $hop */
    public static function holdRedirect(string $browser, array $hop, string $line): void
    {
        self::mutate(self::file('redirects', $browser), static function (array $held) use ($hop, $line): array {
            $held = LensRedirectChains::fresh($held, LensStore::TTL_SECONDS);
            $held[] = $hop + ['line' => $line];

            return array_slice($held, -self::MAX_REDIRECTS);
        });
    }

    public static function adoptInto(Request $request, string $page): void
    {
        $browser = $request->cookies->get(Lens::BROWSER_COOKIE);
        if ($request->query->has('since') || ! is_string($browser) || preg_match('/^[a-f0-9]{32}$/', $browser) !== 1) {
            return;
        }

        $left = $request->query('left');
        LensStore::prepend($page, self::adopt($browser, $page, self::target($request, is_string($left) ? $left : null)));
    }

    /** @return list<string> */
    public static function adopt(string $browser, string $page, ?string $left): array
    {
        $entry = self::read(self::file('browser', $browser))[$page] ?? null;
        $redirects = self::file('redirects', $browser);
        if (! is_array($entry) || ($entry['adopted'] ?? false) === true || ! is_file($redirects)) {
            return [];
        }

        $url = $entry['url'] ?? null;
        $landed = $entry['landed'] ?? null;
        if (! is_string($url) || ! is_numeric($landed)) {
            return [];
        }

        $lines = [];
        self::mutate($redirects, static function (array $held) use ($url, $landed, $left, &$lines): array {
            $held = LensRedirectChains::fresh($held, LensStore::TTL_SECONDS);
            $chain = LensRedirectChains::pick($held, $url, (float) $landed, $left);
            foreach ($chain as $index) {
                $lines[] = $held[$index]['line'];
                unset($held[$index]);
            }

            return array_values($held);
        });

        self::mutate(self::file('browser', $browser), static function (array $pages) use ($page): array {
            if (is_array($pages[$page] ?? null)) {
                $pages[$page]['adopted'] = true;
            }

            return $pages;
        });

        return $lines;
    }

    private static function file(string $prefix, string $browser): string
    {
        return LensStore::directory().DIRECTORY_SEPARATOR.$prefix.'-'.$browser.'.json';
    }

    /** @return array<mixed> */
    private static function read(string $file): array
    {
        $content = is_file($file) ? @file_get_contents($file) : false;
        $decoded = is_string($content) && $content !== '' ? json_decode($content, true) : null;

        return is_array($decoded) ? $decoded : [];
    }

    /** @param  callable(array<mixed>): array<mixed>  $change */
    private static function mutate(string $file, callable $change): void
    {
        $handle = @fopen($file, 'c+');
        if ($handle === false) {
            return;
        }

        try {
            @flock($handle, LOCK_EX);
            $decoded = json_decode((string) stream_get_contents($handle), true);
            $next = $change(is_array($decoded) ? $decoded : []);
            ftruncate($handle, 0);
            rewind($handle);
            fwrite($handle, (string) json_encode($next));
        } finally {
            @flock($handle, LOCK_UN);
            fclose($handle);
        }
    }
}
