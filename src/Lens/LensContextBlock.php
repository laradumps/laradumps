<?php

declare(strict_types=1);

namespace LaraDumps\LaraDumps\Lens;

final class LensContextBlock
{
    private const int DUMP_LINES = 40;

    /** @param array<mixed> $payload */
    public static function render(array $payload, bool $full): string
    {
        $body = is_array($payload['body'] ?? null) ? $payload['body'] : [];
        $id = LensContext::text($payload['id'] ?? null);

        return match (true) {
            self::isException($payload) => self::exception($body, $id),
            ($payload['type'] ?? null) === 'queries' => self::query($payload, $body, $id),
            ($payload['type'] ?? null) === 'lens_screen' => LensContextScreen::render($body, $id, $full),
            ($payload['type'] ?? null) === 'livewire_state' => self::livewire($body, $id, $full),
            Lens::tabOf($payload['type'] ?? null) === 'dumps' => self::dump($payload, $body, $id, $full),
            default => '## '.LensContext::text($payload['type'] ?? null)." · item {$id}\n```json\n".LensContext::json($body, JSON_PRETTY_PRINT)."\n```\n\n",
        };
    }

    /** @param array<mixed> $payload */
    public static function isException(array $payload): bool
    {
        return ($payload['type'] ?? null) === 'log_application' && is_array($payload['body'] ?? null) && is_array($payload['body']['exception'] ?? null);
    }

    /** @param array<mixed> $body */
    private static function exception(array $body, string $id): string
    {
        $exception = is_array($body['exception'] ?? null) ? $body['exception'] : [];
        $trace = is_array($exception['trace'] ?? null) ? $exception['trace'] : [];
        $lines = [
            '## Exception · '.LensContext::text($exception['class'] ?? null)." · item {$id}",
            LensContext::text($body['message'] ?? null),
            'At '.LensContext::text($exception['file'] ?? null).':'.LensContext::text($exception['line'] ?? null),
            ...array_map(fn (mixed $frame): string => '- '.LensContext::text($frame), $trace),
        ];

        return implode("\n", $lines)."\n\n";
    }

    /**
     * @param  array<mixed>  $payload
     * @param  array<mixed>  $body
     */
    private static function query(array $payload, array $body, string $id): string
    {
        $query = is_array($body['query'] ?? null) ? $body['query'] : [];
        $frames = is_array($body['trace'] ?? null) ? $body['trace'] : [];
        $trace = array_map(fn (mixed $frame): string => is_array($frame) ? '- '.LensInspector::relative(LensContext::text($frame['file'] ?? null)).':'.LensContext::text($frame['line'] ?? null) : '', $frames);

        return '## Query · '.LensContext::text($query['time'] ?? null)." ms · item {$id}\n".self::where($payload)
            ."```sql\n".LensContext::text($query['sql'] ?? null)."\n```\n".implode("\n", array_filter($trace, fn (string $line): bool => $line !== ''))."\n\n";
    }

    /**
     * @param  array<mixed>  $payload
     * @param  array<mixed>  $body
     */
    private static function dump(array $payload, array $body, string $id, bool $full): string
    {
        $type = LensContext::text($payload['type'] ?? null);
        $calls = self::calls($payload, $type === 'trace' ? 0 : 1);
        $text = match ($type) {
            'dump' => LensContextValue::render($body['dump'] ?? null),
            'trace' => implode("\n", $calls),
            default => LensContext::json($body, JSON_PRETTY_PRINT),
        };
        $lines = explode("\n", $text);
        if (! $full && count($lines) > self::DUMP_LINES) {
            $text = implode("\n", array_slice($lines, 0, self::DUMP_LINES))."\n… ".(count($lines) - self::DUMP_LINES).' more lines';
        }
        $name = LensContext::text($body['variable_name'] ?? null);

        return '## '.ucfirst($type).($name !== '' ? " {$name}" : '')." · item {$id}\n".self::where($payload)."```\n{$text}\n```\n"
            .($type === 'trace' || $calls === [] ? '' : "Called from:\n- ".implode("\n- ", $full ? $calls : array_slice($calls, 0, self::DUMP_LINES))."\n")."\n";
    }

    /**
     * @param  array<mixed>  $payload
     * @return list<string>
     */
    public static function calls(array $payload, int $from = 0): array
    {
        $calls = [];

        foreach (array_slice(is_array($payload['snippet'] ?? null) ? $payload['snippet'] : [], $from) as $frame) {
            $file = is_array($frame) ? LensInspector::relative(LensContext::text($frame['file'] ?? null)) : '';

            if ($file !== '' && ! str_starts_with($file, 'vendor/') && ! str_contains($file, '/vendor/')) {
                $calls[] = rtrim($file.':'.LensContext::text($frame['line'] ?? null).' '.LensContext::text($frame['route'] ?? null));
            }
        }

        return $calls;
    }

    /** @param array<mixed> $body */
    private static function livewire(array $body, string $id, bool $full): string
    {
        $lines = explode("\n", LensContext::json($body['state'] ?? null, JSON_PRETTY_PRINT));
        $shown = $full ? $lines : array_slice($lines, 0, self::DUMP_LINES);
        $more = count($lines) > count($shown) ? "\n… ".(count($lines) - count($shown)).' more lines' : '';

        return '## Livewire '.LensContext::text($body['name'] ?? null)." · item {$id}\n```json\n".implode("\n", $shown)."{$more}\n```\n\n";
    }

    /** @param array<mixed> $payload */
    private static function where(array $payload): string
    {
        $src = is_array($payload['src'] ?? null) ? $payload['src'] : [];
        $file = LensContext::text($src['file'] ?? null);

        return $file === '' ? '' : 'At '.LensInspector::relative($file).':'.LensContext::text($src['line'] ?? null)."\n";
    }
}
