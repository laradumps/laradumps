<?php

declare(strict_types=1);

namespace LaraDumps\LaraDumps\Lens;

final class LensLivewireState
{
    public const int MAX_BYTES = 262144;

    public static function save(string $page, string $requestId, string $component, string $name, mixed $state): bool
    {
        if (preg_match('/^[a-f0-9]{32}$/', $page) !== 1 || $requestId === '' || $component === '') {
            return false;
        }

        $all = self::read($page);
        $requests = is_array($all[$requestId] ?? null) ? $all[$requestId] : [];
        $requests[$component] = ['name' => $name, 'state' => $state];
        $all[$requestId] = $requests;

        $json = json_encode($all, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
        if ($json === false || strlen($json) > self::MAX_BYTES) {
            return false;
        }

        return @file_put_contents(self::path($page), $json, LOCK_EX) !== false;
    }

    /** @return list<array{id: string, type: string, body: array{name: mixed, state: mixed}}> */
    public static function payloads(mixed $page, mixed $requestId): array
    {
        if (! is_string($page) || preg_match('/^[a-f0-9]{32}$/', $page) !== 1 || ! is_string($requestId)) {
            return [];
        }

        $components = self::read($page)[$requestId] ?? null;
        $payloads = [];
        foreach (is_array($components) ? $components : [] as $id => $component) {
            if (is_array($component)) {
                $payloads[] = ['id' => 'livewire-'.$id, 'type' => 'livewire_state', 'body' => ['name' => $component['name'] ?? '', 'state' => $component['state'] ?? null]];
            }
        }

        return $payloads;
    }

    /** @return array<mixed> */
    private static function read(string $page): array
    {
        $decoded = json_decode((string) @file_get_contents(self::path($page)), true);

        return is_array($decoded) ? $decoded : [];
    }

    private static function path(string $page): string
    {
        return LensStore::directory().DIRECTORY_SEPARATOR.'livewire-'.$page.'.json';
    }
}
