<?php

declare(strict_types=1);

namespace LaraDumps\LaraDumps\Lens;

use LaraDumps\LaraDumpsCore\Actions\Redact;

final class LensContextScreen
{
    private const int ROWS = 40;

    /** @param array<mixed> $body */
    public static function render(array $body, string $id, bool $full): string
    {
        $blocks = is_array($body['blocks'] ?? null) ? $body['blocks'] : [];
        $lines = ['## Screen '.LensContext::text($body['label'] ?? null)." · item {$id}"];

        foreach ($blocks as $block) {
            if (is_array($block)) {
                array_push($lines, ...self::block($block, $full));
            }
        }

        return implode("\n", $lines)."\n\n";
    }

    /**
     * @param  array<mixed>  $block
     * @return list<string>
     */
    private static function block(array $block, bool $full): array
    {
        $title = LensContext::text($block['title'] ?? null);
        $rows = match ($block['kind'] ?? null) {
            'kv' => array_map(self::pair(...), self::list($block['items'] ?? null)),
            'table' => self::table($block),
            'timeline' => array_map(self::entry(...), self::list($block['entries'] ?? null)),
            'tree' => ['```', LensContextValue::render($block['value'] ?? null), '```'],
            default => [],
        };

        $shown = $full ? $rows : array_slice($rows, 0, self::ROWS);
        if (count($rows) > count($shown)) {
            $shown[] = '… '.(count($rows) - count($shown)).' more rows';
        }

        return [...($title !== '' ? ["### {$title}"] : []), ...$shown];
    }

    /**
     * @param  array<mixed>  $block
     * @return list<string>
     */
    private static function table(array $block): array
    {
        $columns = array_map(LensContext::text(...), self::list($block['columns'] ?? null));
        $rows = array_map(
            fn (mixed $row): string => '| '.implode(' | ', array_map(self::inline(...), is_array($row) ? self::list($row['cells'] ?? null) : [])).' |',
            self::list($block['rows'] ?? null)
        );

        return $columns === [] ? $rows : ['| '.implode(' | ', $columns).' |', '|'.str_repeat('---|', count($columns)), ...$rows];
    }

    private static function pair(mixed $item): string
    {
        if (! is_array($item)) {
            return '';
        }

        $key = LensContext::text($item['key'] ?? null);
        $redacted = Redact::apply([$key => $item['value'] ?? null])['value'];

        return '- '.$key.': '.self::inline(is_array($redacted) ? ($redacted[$key] ?? null) : null);
    }

    private static function entry(mixed $entry): string
    {
        if (! is_array($entry)) {
            return '';
        }

        $ms = is_numeric($entry['ms'] ?? null) ? " · {$entry['ms']} ms" : '';
        $tag = LensContext::text($entry['tag'] ?? null);

        return '- '.LensContext::text($entry['label'] ?? null).($tag !== '' ? " · {$tag}" : '').$ms;
    }

    private static function inline(mixed $value): string
    {
        $text = is_array($value) ? LensContextValue::render($value) : LensContext::text($value);

        return str_replace(['|', "\n"], ['\\|', ' '], (string) preg_replace('/\n\s+/', ' ', $text));
    }

    /** @return list<mixed> */
    private static function list(mixed $value): array
    {
        return is_array($value) ? array_values($value) : [];
    }
}
