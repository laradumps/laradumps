<?php

declare(strict_types=1);

namespace LaraDumps\LaraDumps\Lens;

use LaraDumps\LaraDumpsCore\Actions\{Redact, WireEncoder};

final class LensScreenFormatter
{
    /** @param array<string, mixed> $block */
    public static function blockItemCount(array $block): int
    {
        return match ($block['kind'] ?? '') {
            'table' => is_array($block['rows'] ?? null) ? count($block['rows']) : 0,
            'timeline' => is_array($block['entries'] ?? null) ? count($block['entries']) : 0,
            'kv' => is_array($block['items'] ?? null) ? count($block['items']) : 0,
            'tree' => 1,
            default => 0,
        };
    }

    /**
     * @param  array<string, mixed>|list<mixed>  $row
     * @return array{cells: list<string|int|float|bool|null>, badge: ?string, duration: ?float, detail: mixed, at?: float}
     */
    public static function normalizeRow(array $row): array
    {
        if (array_is_list($row)) {
            return [
                'cells' => array_map(self::cell(...), $row),
                'badge' => null,
                'duration' => null,
                'detail' => null,
            ];
        }

        $cells = is_array($row['cells'] ?? null) ? $row['cells'] : [];

        $normalized = [
            'cells' => array_map(self::cell(...), array_values($cells)),
            'badge' => self::badge($row['badge'] ?? null),
            'duration' => isset($row['duration']) && is_numeric($row['duration']) ? round((float) $row['duration'], 2) : null,
            'detail' => array_key_exists('detail', $row) && $row['detail'] !== null ? self::scalarOrTree($row['detail']) : null,
        ];

        if (isset($row['at']) && is_numeric($row['at'])) {
            $normalized['at'] = round((float) $row['at'], 2);
        }

        return $normalized;
    }

    public static function cell(mixed $value): string|int|float|bool|null
    {
        if ($value === null || is_scalar($value)) {
            return $value;
        }

        return (string) json_encode($value, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }

    public static function badge(mixed $badge): ?string
    {
        return in_array($badge, ['info', 'success', 'warning', 'error'], true) ? $badge : null;
    }

    public static function scalarOrTree(mixed $value): mixed
    {
        if ($value === null || is_scalar($value)) {
            return $value;
        }

        return self::tree($value);
    }

    public static function tree(mixed $value): mixed
    {
        return Redact::apply(WireEncoder::encode($value)[0])['value'];
    }
}
