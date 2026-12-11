<?php

declare(strict_types=1);

namespace LaraDumps\LaraDumps\Lens;

final class LensContextValue
{
    public static function render(mixed $dump): string
    {
        if (is_array($dump) && array_key_exists('ld', $dump)) {
            return self::node($dump['ld'], 0);
        }

        return is_string($dump) ? $dump : LensContext::json($dump);
    }

    private static function node(mixed $node, int $depth): string
    {
        if (! is_array($node)) {
            return LensContext::json($node);
        }

        $value = is_scalar($node['v'] ?? null) ? (string) $node['v'] : '';

        return match ($node['t'] ?? null) {
            'f', 'c' => $value,
            's' => LensContext::json($value).(($node['cut'] ?? 0) !== 0 ? '…' : ''),
            default => self::hash($node, $depth),
        };
    }

    /** @param array<mixed> $node */
    private static function hash(array $node, int $depth): string
    {
        $pairs = is_array($node['k'] ?? null) ? $node['k'] : [];
        $label = self::label($node, count($pairs));

        if (($node['ref'] ?? null) === 1) {
            return $label.' (seen above)';
        }

        $pad = str_repeat('  ', $depth + 1);
        $lines = [$label.' {', ...self::pairs($pairs, $depth + 1)];

        if (is_int($node['cut'] ?? null) && $node['cut'] > 0) {
            $lines[] = $pad.'… '.$node['cut'].' more';
        }

        return implode("\n", $lines)."\n".str_repeat('  ', $depth).'}';
    }

    /** @param array<mixed> $node */
    private static function label(array $node, int $count): string
    {
        $class = is_scalar($node['c'] ?? null) ? (string) $node['c'] : '';

        return match ($node['t'] ?? null) {
            'o' => $class,
            'r' => 'resource '.$class,
            default => 'array:'.$count,
        };
    }

    /**
     * @param  array<mixed>  $pairs
     * @return list<string>
     */
    private static function pairs(array $pairs, int $depth): array
    {
        $lines = [];
        foreach ($pairs as $pair) {
            if (is_array($pair) && count($pair) === 2) {
                $lines[] = str_repeat('  ', $depth).LensContext::text($pair[0] ?? null).' => '.self::node($pair[1] ?? null, $depth);
            }
        }

        return $lines;
    }
}
