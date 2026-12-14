<?php

declare(strict_types=1);

namespace LaraDumps\LaraDumps\Lens;

use LaraDumps\LaraDumpsCore\Actions\Config;

final class LensSecurity
{
    private const array NOT_DUMPS = [
        'patch', 'context', 'time_track', 'json_validate', 'validate',
        'jobs', 'log_application', 'profiler', 'mail', 'brain', 'http', 'too_large',
        'clear', 'cleared', 'removed', 'gate', 'cache', 'command', 'schedule', 'lens_screen', 'lens_span',
    ];

    /** @var array<string, string> */
    private static array $assetHashes = [];

    public static function tabOf(mixed $type): ?string
    {
        $map = [
            'queries' => 'queries',
            'log_application' => 'logs',
            'jobs' => 'jobs',
            'mail' => 'mail',
            'brain' => 'brain',
            'http' => 'http',
            'gate' => 'auth',
            'cache' => 'cache',
            'command' => 'artisan',
            'schedule' => 'artisan',
        ];

        if (is_string($type) && isset($map[$type])) {
            return $map[$type];
        }

        return is_string($type) && ! in_array($type, self::NOT_DUMPS, true) ? 'dumps' : null;
    }

    /** @return list<string> */
    public static function mutedTabs(mixed $cookie): array
    {
        if (! is_string($cookie) || $cookie === '') {
            return [];
        }

        return array_values(array_intersect(Lens::TABS, explode(',', $cookie)));
    }

    /** @return array<string, bool> */
    public static function parseFlagsCookie(mixed $raw): array
    {
        if (! is_string($raw) || $raw === '' || strlen($raw) > 4096) {
            return [];
        }

        $decoded = json_decode($raw, true);
        if (! is_array($decoded)) {
            return [];
        }

        $out = [];
        foreach ($decoded as $key => $val) {
            if (count($out) >= 50) {
                break;
            }
            if (is_string($key) && preg_match('/^[a-zA-Z0-9._:\\\\-]{1,160}$/', $key) === 1 && is_bool($val)) {
                $out[$key] = $val;
            }
        }

        return $out;
    }

    public static function token(string $page, mixed $browser): ?string
    {
        $appKey = config('app.key');
        if (! is_string($appKey) || $appKey === '' || ! is_string($browser) || preg_match('/^[a-f0-9]{32}$/', $browser) !== 1) {
            return null;
        }

        return hash_hmac('sha256', 'laradumps-lens|'.$page.'|'.$browser, $appKey);
    }

    public static function ignoredPath(string $path): bool
    {
        $prefixes = ['_laradumps', '_boost', self::configuredPrefix('debugbar.route_prefix', '_debugbar'), self::configuredPrefix('horizon.path', 'horizon'), self::configuredPrefix('telescope.path', 'telescope')];

        foreach ($prefixes as $prefix) {
            if ($path === $prefix || str_starts_with($path, $prefix.'/')) {
                return true;
            }
        }

        return false;
    }

    private static function configuredPrefix(string $key, string $default): string
    {
        $value = config($key);

        return is_string($value) && trim($value, '/') !== '' ? trim($value, '/') : $default;
    }

    public static function debug(): bool
    {
        try {
            return config('app.debug') === true;
        } catch (\Throwable) {
            return false;
        }
    }

    public static function allowedRequest(object $request): bool
    {
        if (! method_exists($request, 'getHost') || ! isset($request->headers) || ! is_object($request->headers) || ! method_exists($request->headers, 'has')) {
            return false;
        }

        if (self::hasForwardedHeader($request->headers)) {
            return false;
        }

        $rawHost = $request->getHost();
        $host = strtolower(is_string($rawHost) ? $rawHost : '');
        $host = preg_replace('/:\d+$/', '', $host) ?? $host;

        /** @var list<string> $allowedHosts */
        $allowedHosts = (array) Config::get('lens.hosts', []);

        if (in_array($host, $allowedHosts, true)) {
            return true;
        }

        // The Host header is the client's word: a local name counts only on an app whose own URL is local.
        return self::isLocalHost($host) && self::appUrlIsLocal();
    }

    private static function appUrlIsLocal(): bool
    {
        try {
            $url = config('app.url');
        } catch (\Throwable) {
            return false;
        }
        $host = is_string($url) ? parse_url($url, PHP_URL_HOST) : null;

        return is_string($host) && self::isLocalHost(strtolower($host));
    }

    public static function assetHash(string $file): string
    {
        if (isset(self::$assetHashes[$file])) {
            return self::$assetHashes[$file];
        }

        $path = __DIR__.'/../../resources/lens/'.$file;
        $modified = @filemtime($path);
        $size = @filesize($path);

        if ($modified === false || $size === false) {
            return self::$assetHashes[$file] = 'dev';
        }

        return self::$assetHashes[$file] = substr(hash('xxh3', $modified.'|'.$size), 0, 8);
    }

    private static function hasForwardedHeader(object $headers): bool
    {
        foreach (['X-Forwarded-For', 'X-Forwarded-Host', 'Forwarded'] as $name) {
            if (method_exists($headers, 'has') && $headers->has($name) === true) {
                return true;
            }
        }

        return false;
    }

    private static function isLocalHost(string $host): bool
    {
        return in_array($host, ['localhost', '127.0.0.1', '[::1]', '::1'], true)
            || str_ends_with($host, '.test')
            || str_ends_with($host, '.localhost');
    }
}
