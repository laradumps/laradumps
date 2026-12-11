<?php

declare(strict_types=1);

namespace LaraDumps\LaraDumps\Lens;

use LaraDumps\LaraDumpsCore\Actions\Redact;

/**
 * @phpstan-import-type Shape from LensCompare
 *
 * @phpstan-type Section array{id: string, text: \Closure(): string}
 */
final class LensContext
{
    public const int MAX_CHARS = 16000;

    /** @param array<mixed> $record */
    public static function render(array $record, ?string $item = null, int $maxChars = self::MAX_CHARS): ?string
    {
        $payloads = [...self::payloads($record), ...LensLivewireState::payloads($record['page'] ?? null, $record['id'] ?? null)];
        $record = self::redact(array_diff_key($record, ['payloads' => true]));
        $out = self::header($record);

        if ($item !== null) {
            $picked = self::find($payloads, $item);
            if ($picked === null) {
                return null;
            }
            $out .= LensContextBlock::render(self::redact($picked), true);
        }

        $sections = array_values(array_filter(self::sections($record, $payloads), fn (array $section): bool => $section['id'] !== $item));

        return self::fit($out, $sections, $maxChars);
    }

    /**
     * @param  list<Section>  $sections
     */
    private static function fit(string $out, array $sections, int $maxChars): string
    {
        foreach ($sections as $i => $section) {
            $text = ($section['text'])();
            if (strlen($out) + strlen($text) > $maxChars) {
                $rest = array_slice($sections, $i);
                $ids = array_filter(array_column($rest, 'id'), fn (string $id): bool => $id !== '');

                return $out.count($rest).' more, run with --item: '.implode(', ', $ids)."\n";
            }
            $out .= $text;
        }

        return $out;
    }

    /** @param array<mixed> $record */
    private static function header(array $record): string
    {
        $id = self::text($record['id'] ?? null);
        $at = (int) LensInspector::number($record['started_at'] ?? 0);
        $lines = [
            '# Lens context · '.self::text($record['method'] ?? null).' '.self::text($record['path'] ?? null)." · req {$id} · ".date('Y-m-d H:i', $at),
            '',
            '- Status: '.self::text($record['status'] ?? null).' · '.round(LensInspector::number($record['duration_ms'] ?? 0), 1).' ms · git '.LensCompare::gitLabel($record['git'] ?? null),
        ];

        $route = self::route($record);
        if ($route !== '') {
            $lines[] = '- Route: '.$route;
        }

        $lines[] = '- Summary: '.self::summary(is_array($record['summary'] ?? null) ? $record['summary'] : []);
        $lines[] = "- More: php artisan lens:context {$id} --item=ID, php artisan lens:queries {$id}";

        return implode("\n", $lines)."\n\n";
    }

    /** @param array<mixed> $record */
    private static function route(array $record): string
    {
        $route = self::text($record['route_uri'] ?? $record['route'] ?? null);
        $action = self::text($record['action'] ?? null);

        if ($action === '' || $action === $route) {
            return $route;
        }

        return trim($route.' → '.$action.self::source($action));
    }

    private static function source(string $action): string
    {
        [$class, $method] = explode('@', $action, 2) + [1 => '__invoke'];

        try {
            $reflection = new \ReflectionMethod($class, $method);
        } catch (\ReflectionException) {
            return '';
        }

        $file = $reflection->getFileName();

        return $file === false ? '' : ' ('.LensInspector::relative($file).':'.$reflection->getStartLine().')';
    }

    /** @param array<mixed> $summary */
    private static function summary(array $summary): string
    {
        $parts = [
            (int) LensInspector::number($summary['queries'] ?? 0).' queries ('.round(LensInspector::number($summary['query_ms'] ?? 0), 1).' ms)',
            'N+1 ×'.(int) LensInspector::number($summary['n_plus_one'] ?? 0),
            (int) LensInspector::number($summary['dumps'] ?? 0).' dumps',
        ];

        foreach (['failed' => 'failed', 'dropped' => 'past the cap'] as $key => $label) {
            $n = (int) LensInspector::number($summary[$key] ?? 0);
            if ($n > 0) {
                $parts[] = "{$n} {$label}";
            }
        }

        return implode(' · ', $parts);
    }

    /**
     * @param  array<mixed>  $record
     * @param  list<array<mixed>>  $payloads
     * @return list<Section>
     */
    private static function sections(array $record, array $payloads): array
    {
        $summary = is_array($record['summary'] ?? null) ? $record['summary'] : [];
        $shapes = LensBaselines::shapes($payloads, is_array($summary['overflow_shapes'] ?? null) ? $summary['overflow_shapes'] : []);
        usort($shapes, fn (array $a, array $b): int => [$b['count'], $b['ms']] <=> [$a['count'], $a['ms']]);

        return [
            ...self::sectionsOf(array_filter($payloads, LensContextBlock::isException(...))),
            ...array_map(fn (array $shape): array => ['id' => $shape['payload'] ?? '', 'text' => fn (): string => self::shape($shape)], $shapes),
            ...self::sectionsOf(array_filter($payloads, fn (array $payload): bool => Lens::tabOf($payload['type'] ?? null) === 'dumps')),
            ...self::sectionsOf(array_filter($payloads, fn (array $payload): bool => in_array($payload['type'] ?? null, ['lens_screen', 'livewire_state'], true))),
        ];
    }

    /**
     * @param  array<array<mixed>>  $payloads
     * @return list<Section>
     */
    private static function sectionsOf(array $payloads): array
    {
        return array_values(array_map(fn (array $payload): array => ['id' => self::text($payload['id'] ?? null), 'text' => fn (): string => LensContextBlock::render(self::redact($payload), false)], $payloads));
    }

    /** @param Shape $shape */
    private static function shape(array $shape): string
    {
        $where = $shape['file'] === null ? 'Past the cap: counted, not kept' : LensInspector::relative($shape['file']).':'.$shape['line'];
        $title = "## Query ×{$shape['count']} · {$shape['ms']} ms".($shape['n_plus_one'] ? ' · N+1' : '').($shape['payload'] !== null ? " · item {$shape['payload']}" : '');

        return "{$title}\n{$where}\n```sql\n".self::text(Redact::apply(mb_strimwidth($shape['sql'], 0, 300, '…'))['value'])."\n```\n\n";
    }

    /**
     * @param  array<mixed>  $record
     * @return list<array<mixed>>
     */
    private static function payloads(array $record): array
    {
        $payloads = is_array($record['payloads'] ?? null) ? $record['payloads'] : [];

        return array_values(array_filter($payloads, is_array(...)));
    }

    /**
     * @param  list<array<mixed>>  $payloads
     * @return null|array<mixed>
     */
    private static function find(array $payloads, string $item): ?array
    {
        foreach ($payloads as $payload) {
            if (($payload['id'] ?? null) === $item) {
                return $payload;
            }
        }

        return null;
    }

    /**
     * @param  array<mixed>  $value
     * @return array<mixed>
     */
    private static function redact(array $value): array
    {
        $redacted = Redact::apply($value)['value'];

        return is_array($redacted) ? $redacted : [];
    }

    public static function text(mixed $value): string
    {
        return is_scalar($value) ? (string) $value : '';
    }

    public static function json(mixed $value, int $flags = 0): string
    {
        $json = json_encode($value, $flags | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);

        return $json === false ? '' : $json;
    }
}
