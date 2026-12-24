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

        return LensFile::rewrite(self::path($page), static function (mixed $handle) use ($requestId, $component, $name, $state): ?string {
            $all = LensFile::decode((string) stream_get_contents($handle));
            $requests = is_array($all[$requestId] ?? null) ? $all[$requestId] : [];
            $requests[$component] = ['name' => $name, 'state' => $state];
            $all[$requestId] = $requests;

            $json = json_encode($all, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);

            return $json === false || strlen($json) > self::MAX_BYTES ? null : $json;
        });
    }

    /** @return list<array{id: string, type: string, body: array{name: mixed, state: mixed}}> */
    public static function payloads(mixed $page, mixed $requestId): array
    {
        if (! is_string($page) || preg_match('/^[a-f0-9]{32}$/', $page) !== 1 || ! is_string($requestId)) {
            return [];
        }

        $components = LensFile::readJson(self::path($page))[$requestId] ?? null;
        $payloads = [];
        foreach (is_array($components) ? $components : [] as $id => $component) {
            if (is_array($component)) {
                $payloads[] = ['id' => 'livewire-'.$id, 'type' => 'livewire_state', 'body' => ['name' => $component['name'] ?? '', 'state' => $component['state'] ?? null]];
            }
        }

        return $payloads;
    }

    private static function path(string $page): string
    {
        return LensStore::directory().DIRECTORY_SEPARATOR.'livewire-'.$page.'.json';
    }
}
