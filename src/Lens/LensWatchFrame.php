<?php

declare(strict_types=1);

namespace LaraDumps\LaraDumps\Lens;

use Laravel\Prompts\Concerns\Colors;

/**
 * Draws one full-screen frame of lens:watch: header, tab bar, list beside (or above) the detail, and the key line.
 *
 * @phpstan-import-type WatchRow from LensWatchFeed
 */
final readonly class LensWatchFrame
{
    use Colors;

    private const int SPLIT_AT = 110;

    private const array WIDTHS = [
        'requests' => [8, 0, 6, 6, 4, 22],
        'queries' => [5, 7, 0, 30],
        'jobs' => [8, 0, 9, 6, 16],
        'dumps' => [8, 0, 30],
    ];

    public function __construct(private LensWatchScreen $screen) {}

    public function render(int $cols, int $lines, string $title): string
    {
        $cols = max(20, $cols);
        $lines = max(6, $lines);

        $frame = [
            $this->bold(self::fit(' LaraDumps Lens · '.$title.' · live', $cols)),
            $this->tabBar($cols),
            $this->dim(str_repeat('─', $cols)),
            ...($cols >= self::SPLIT_AT ? $this->split($cols, $lines - 4) : $this->stacked($cols, $lines - 4)),
            $this->footer($cols),
        ];

        return "\e[H".implode("\e[K\n", $frame)."\e[K\e[J";
    }

    /** Cuts and pads text to a width, and drops control characters so stored values can't move the cursor. */
    public static function fit(string $text, int $width): string
    {
        $cut = mb_strimwidth(self::clean($text), 0, max(1, $width), '…');

        return $cut.str_repeat(' ', max(0, $width - mb_strwidth($cut)));
    }

    /** Replaces control characters (escape sequences, new lines) with spaces. */
    public static function clean(string $text): string
    {
        return (string) preg_replace('/[\x00-\x1F\x7F]/u', ' ', $text);
    }

    private function tabBar(int $cols): string
    {
        $plain = '';
        $styled = '';
        $number = 1;

        foreach (LensWatchFeed::TABS as $tab => $label) {
            $part = " {$number} {$label} ".count($this->screen->data[$tab]).' ';
            $plain .= $part.' ';
            $styled .= ($tab === $this->screen->tab ? $this->inverse($this->bold($part)) : $part).' ';
            $number++;
        }

        if (mb_strwidth($plain) >= $cols) {
            return $this->bold(self::fit($plain, $cols));
        }

        $problems = count(array_filter($this->screen->data['requests'], static fn (array $row): bool => $row['problem']));
        $notes = implode(' · ', array_filter([
            $problems > 0 ? "{$problems} with problems" : '',
            $this->screen->queriesOf !== null ? 'queries of '.$this->screen->queriesOf : '',
            $this->screen->problemsOnly ? 'problems only' : '',
            $this->screen->search !== '' ? 'search: '.$this->screen->search : '',
        ], static fn (string $note): bool => $note !== ''));

        return $styled.$this->yellow(self::fit($notes, max(1, $cols - mb_strwidth($plain))));
    }

    /** @return list<string> */
    private function split(int $cols, int $height): array
    {
        $listWidth = (int) floor($cols * 0.58);
        $list = $this->listLines($listWidth, $height);
        $detail = $this->detailLines($cols - $listWidth - 3, $height);
        $out = [];

        foreach ($list as $i => $line) {
            $out[] = $line.$this->dim(' │ ').($detail[$i] ?? '');
        }

        return $out;
    }

    /** @return list<string> */
    private function stacked(int $cols, int $height): array
    {
        $listHeight = max(3, (int) floor($height * 0.6));

        return [
            ...$this->listLines($cols, $listHeight),
            $this->dim(str_repeat('─', $cols)),
            ...$this->detailLines($cols, max(1, $height - $listHeight - 1)),
        ];
    }

    /** @return list<string> */
    private function listLines(int $width, int $height): array
    {
        $tab = $this->screen->tab;
        $rows = $this->screen->rows();
        $cursor = $this->screen->cursor[$tab] ?? 0;
        $widths = $this->widths($tab, $width);
        $visible = max(1, $height - 1);
        $start = max(0, min($cursor - intdiv($visible, 2), count($rows) - $visible));
        $out = [$this->dim(self::fit($this->cells(LensWatchFeed::COLUMNS[$tab] ?? [], $widths), $width))];

        foreach (array_slice($rows, $start, $visible, true) as $i => $row) {
            $line = self::fit($this->cells($row['cells'], $widths), $width);
            $out[] = match (true) {
                $i === $cursor => $this->inverse($line),
                $row['problem'] => $this->yellow($line),
                default => $line,
            };
        }

        if ($rows === []) {
            $out[] = $this->dim(self::fit($this->emptyText(), $width));
        }

        return array_pad($out, $height, str_repeat(' ', $width));
    }

    /** @return list<string> */
    private function detailLines(int $width, int $height): array
    {
        $row = $this->screen->selected();
        $lines = $this->wrap($row === null ? [] : $row['detail'], $width);

        return array_map(static fn (string $line): string => self::fit($line, $width), array_slice(array_pad($lines, $height, ''), 0, $height));
    }

    private function footer(int $cols): string
    {
        if ($this->screen->searching) {
            return self::fit('/'.$this->screen->search.'▌  Enter keep · Esc clear', $cols);
        }

        if ($this->screen->flash !== '') {
            return $this->green(self::fit($this->screen->flash, $cols));
        }

        $back = $this->screen->queriesOf !== null ? '  Esc back' : '';

        return $this->dim(self::fit('↑↓ move  1-4 tabs  Enter queries'.$back.'  / search  p problems  c copy  q quit', $cols));
    }

    private function emptyText(): string
    {
        return match (true) {
            $this->screen->search !== '' || $this->screen->problemsOnly => 'Nothing matches. Esc clears the search, p shows everything.',
            default => 'Nothing yet. Lens records while APP_DEBUG=true: open a page or run a job.',
        };
    }

    /** @return list<int> */
    private function widths(string $tab, int $width): array
    {
        $fixed = self::WIDTHS[$tab] ?? [0];
        $flex = max(8, $width - array_sum($fixed) - (count($fixed) - 1));

        return array_map(static fn (int $w): int => $w === 0 ? $flex : $w, $fixed);
    }

    /**
     * @param  list<string>  $cells
     * @param  list<int>  $widths
     */
    private function cells(array $cells, array $widths): string
    {
        $out = [];
        foreach ($widths as $i => $w) {
            $out[] = self::fit($cells[$i] ?? '', $w);
        }

        return implode(' ', $out);
    }

    /**
     * @param  list<string>  $lines
     * @return list<string>
     */
    private function wrap(array $lines, int $width): array
    {
        $out = [];

        foreach ($lines as $line) {
            $rest = self::clean(str_replace("\t", '    ', $line));
            do {
                $part = mb_strimwidth($rest, 0, max(1, $width));
                $space = mb_strrpos($part, ' ');
                $part = $part !== $rest && $space !== false && $space > 0 ? mb_substr($part, 0, $space + 1) : $part;
                $out[] = rtrim($part);
                $rest = mb_substr($rest, max(1, mb_strlen($part)));
            } while ($rest !== '');
        }

        return $out;
    }
}
