<?php

declare(strict_types=1);

namespace LaraDumps\LaraDumps\Lens;

final class LensPackagist
{
    /** @var null|\Closure(string): ?string */
    private static ?\Closure $fetcher = null;

    /**
     * @api
     *
     * @param  null|\Closure(string): ?string  $fetcher
     */
    public static function fetchUsing(?\Closure $fetcher): void
    {
        self::$fetcher = $fetcher;
    }

    /** @return array{0: ?string, 1: ?string} */
    public static function latest(string $name, string $version): array
    {
        $dev = str_ends_with($version, '-dev') || str_starts_with($version, 'dev-');
        $versions = self::versions($name, $dev);

        return $dev ? self::sameBranch($versions, $version) : self::newestTag($versions, $version);
    }

    /** @return list<array{version: string, reference: ?string}> */
    private static function versions(string $name, bool $dev): array
    {
        $file = $name.($dev ? '~dev' : '').'.json';
        foreach (['https://packagist.org/p2/', 'https://repo.packagist.org/p2/'] as $host) {
            $decoded = json_decode((string) self::fetch($host.$file), true);
            $packages = is_array($decoded) ? ($decoded['packages'] ?? null) : null;
            $entries = is_array($packages) ? ($packages[$name] ?? null) : null;
            if (is_array($entries) && $entries !== []) {
                return self::expand($entries);
            }
        }

        return [];
    }

    /**
     * @param  array<mixed>  $entries
     * @return list<array{version: string, reference: ?string}>
     */
    private static function expand(array $entries): array
    {
        $versions = [];
        $reference = null;
        foreach ($entries as $entry) {
            if (! is_array($entry) || ! is_string($entry['version'] ?? null)) {
                continue;
            }

            $source = $entry['source'] ?? null;
            $reference = is_array($source) && is_string($source['reference'] ?? null) ? $source['reference'] : $reference;
            $versions[] = ['version' => $entry['version'], 'reference' => $reference];
        }

        return $versions;
    }

    /**
     * @param  list<array{version: string, reference: ?string}>  $versions
     * @return array{0: ?string, 1: ?string}
     */
    private static function sameBranch(array $versions, string $version): array
    {
        foreach ($versions as $entry) {
            if ($entry['version'] === $version) {
                return [$entry['version'], $entry['reference']];
            }
        }

        return [null, null];
    }

    /**
     * @param  list<array{version: string, reference: ?string}>  $versions
     * @return array{0: ?string, 1: ?string}
     */
    private static function newestTag(array $versions, string $version): array
    {
        $allowPre = preg_match('/-(alpha|beta|rc)/i', $version) === 1;
        $best = [null, null];
        foreach ($versions as $entry) {
            $candidate = ltrim($entry['version'], 'v');
            if (! $allowPre && preg_match('/-(alpha|beta|rc|dev)/i', $candidate) === 1) {
                continue;
            }

            if ($best[0] === null || version_compare($candidate, ltrim($best[0], 'v'), '>')) {
                $best = [$entry['version'], $entry['reference']];
            }
        }

        return $best;
    }

    private static function fetch(string $url): ?string
    {
        if (self::$fetcher instanceof \Closure) {
            return (self::$fetcher)($url);
        }

        $context = stream_context_create(['http' => ['timeout' => 3, 'header' => "User-Agent: LaraDumps Lens\r\nAccept: application/json\r\n"]]);
        $body = @file_get_contents($url, false, $context);

        return is_string($body) ? $body : null;
    }
}
