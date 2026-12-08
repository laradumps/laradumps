<?php

declare(strict_types=1);

namespace LaraDumps\LaraDumps\Lens;

use Random\RandomException;

final class LensStoreEncoder
{
    public static function markLimit(string $file, string $page): void
    {
        $tail = (string) @file_get_contents($file, false, null, max(0, (int) filesize($file) - 256));

        if (! str_contains($tail, '"kind":"limit"')) {
            @file_put_contents($file, json_encode(['id' => 'limit-'.$page, 'kind' => 'limit', 'payloads' => [], 'summary' => ['limit' => 'page_bytes']])."\n", FILE_APPEND | LOCK_EX);
        }
    }

    /**
     * @param  array<string, mixed>  $record
     *
     * @throws RandomException
     */
    public static function encode(array $record): ?string
    {
        $flags = JSON_INVALID_UTF8_SUBSTITUTE | JSON_PARTIAL_OUTPUT_ON_ERROR;
        $payloads = is_array($record['payloads'] ?? null) ? $record['payloads'] : [];
        unset($record['payloads']);

        $encoded = self::encodePayloads($payloads, $flags, is_string($record['id'] ?? null) ? $record['id'] : '');
        $line = json_encode($record === [] ? new \stdClass() : $record, $flags);
        if ($line === false) {
            return null;
        }

        return LensEnvGuard::scrub(substr($line, 0, -1).($line === '{}' ? '' : ',').'"payloads":['.implode(',', $encoded).']}');
    }

    /**
     * @param  array<mixed>  $payloads
     * @return list<string>
     */
    private static function encodePayloads(array $payloads, int $flags, string $trace): array
    {
        $encoded = [];
        foreach ($payloads as $payload) {
            if (! is_array($payload)) {
                continue;
            }

            /** @var array<string, mixed> $payloadMap */
            $payloadMap = $payload;
            $json = self::encodePayload($payloadMap, $flags, $trace);
            if ($json !== false) {
                $encoded[] = $json;
            }
        }

        return $encoded;
    }

    /** @param array<string, mixed> $payload */
    private static function encodePayload(array $payload, int $flags, string $trace): string|false
    {
        $json = json_encode($payload, $flags);
        if ($json !== false && strlen($json) <= LensStore::MAX_PAYLOAD_BYTES) {
            return $json;
        }

        $head = array_intersect_key($payload, array_flip(['id', 'type', 'trace', 'src', 'label', 'at']));
        $head += ['id' => bin2hex(random_bytes(8)), 'type' => 'dump', 'trace' => $trace];
        $remainder = array_diff_key($payload, $head);

        foreach ([[4096, 100], [512, 20]] as [$string, $items]) {
            $shrunk = self::shrink($remainder, $string, $items);
            $extra = is_array($shrunk) ? $shrunk : ['value' => $shrunk];
            $json = json_encode($head + $extra + ['truncated' => true], $flags);
            if ($json !== false && strlen($json) <= LensStore::MAX_PAYLOAD_BYTES) {
                return $json;
            }
        }

        return json_encode($head + ['truncated' => true], $flags);
    }

    private static function shrink(mixed $value, int $string, int $items): mixed
    {
        if (is_string($value)) {
            return strlen($value) > $string ? mb_strcut($value, 0, $string) : $value;
        }

        if (! is_array($value)) {
            return $value;
        }

        return array_map(fn (mixed $item): mixed => self::shrink($item, $string, $items), array_slice($value, 0, $items, true));
    }
}
