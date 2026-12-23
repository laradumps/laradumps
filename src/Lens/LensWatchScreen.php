<?php

declare(strict_types=1);

namespace LaraDumps\LaraDumps\Lens;

use Closure;
use Laravel\Prompts\Key;

/**
 * The state of the lens:watch full screen and what each key does to it.
 *
 * @phpstan-import-type WatchRow from LensWatchFeed
 * @phpstan-import-type WatchSnapshot from LensWatchFeed
 */
final class LensWatchScreen
{
    private const string PAGE_UP = "\e[5~";

    private const string PAGE_DOWN = "\e[6~";

    private const array TAB_KEYS = ['1' => 'requests', '2' => 'queries', '3' => 'jobs', '4' => 'dumps'];

    public string $tab = 'requests';

    public bool $problemsOnly = false;

    public bool $searching = false;

    public string $search = '';

    public ?string $queriesOf = null;

    public string $flash = '';

    public ?string $copy = null;

    /** @var array<string, int> */
    public array $cursor = [];

    /** @var WatchSnapshot */
    public array $data = ['requests' => [], 'queries' => [], 'jobs' => [], 'dumps' => []];

    private string $signature = '-';

    /** @param Closure(?string): WatchSnapshot $load */
    public function __construct(private readonly Closure $load) {}

    public function refreshIfChanged(): void
    {
        if (LensWatchFeed::changed($this->signature)) {
            $this->refresh();
        }
    }

    public function refresh(): void
    {
        $this->data = ($this->load)($this->queriesOf);
        $this->move(0);
    }

    /** @return list<WatchRow> */
    public function rows(): array
    {
        $needle = mb_strtolower($this->search);

        return array_values(array_filter(
            $this->data[$this->tab] ?? [],
            fn (array $row): bool => (! $this->problemsOnly || $row['problem'])
                && ($needle === '' || str_contains(mb_strtolower(implode(' ', $row['cells'])), $needle)),
        ));
    }

    /** @return null|WatchRow */
    public function selected(): ?array
    {
        return $this->rows()[$this->cursor[$this->tab] ?? 0] ?? null;
    }

    /** Returns false when the key quits. */
    public function key(string $key): bool
    {
        return match (true) {
            $key === Key::CTRL_C => false,
            $this->searching => $this->type($key),
            $key === 'q' => false,
            isset(self::TAB_KEYS[$key]) => $this->switchTab(self::TAB_KEYS[$key]),
            in_array($key, [Key::UP, Key::UP_ARROW, 'k'], true) => $this->move(-1),
            in_array($key, [Key::DOWN, Key::DOWN_ARROW, 'j'], true) => $this->move(1),
            $key === self::PAGE_UP => $this->move(-10),
            $key === self::PAGE_DOWN => $this->move(10),
            in_array($key, [Key::TAB, Key::RIGHT, Key::RIGHT_ARROW], true) => $this->cycle(1),
            in_array($key, [Key::SHIFT_TAB, Key::LEFT, Key::LEFT_ARROW], true) => $this->cycle(-1),
            in_array($key, [Key::ENTER, "\r"], true) => $this->open(),
            $key === Key::ESCAPE => $this->back(),
            $key === 'p' => $this->toggleProblems(),
            $key === '/' => $this->startSearch(),
            $key === 'c' => $this->copySelected(),
            default => true,
        };
    }

    private function move(int $by): bool
    {
        $last = max(0, count($this->rows()) - 1);
        $this->cursor[$this->tab] = max(0, min($last, ($this->cursor[$this->tab] ?? 0) + $by));

        return true;
    }

    private function switchTab(string $tab): bool
    {
        $this->tab = $tab;
        $this->flash = '';

        return $this->move(0);
    }

    private function cycle(int $by): bool
    {
        $tabs = array_keys(LensWatchFeed::TABS);
        $at = (int) array_search($this->tab, $tabs, true);

        return $this->switchTab($tabs[($at + $by + count($tabs)) % count($tabs)]);
    }

    private function open(): bool
    {
        $row = $this->selected();
        if ($this->tab !== 'requests' || $row === null || $row['id'] === '') {
            return true;
        }

        $this->queriesOf = $row['id'];
        $this->cursor['queries'] = 0;
        $this->refresh();

        return $this->switchTab('queries');
    }

    private function back(): bool
    {
        $this->search = '';

        if ($this->queriesOf !== null) {
            $this->queriesOf = null;
            $this->refresh();
        }

        return $this->move(0);
    }

    private function toggleProblems(): bool
    {
        $this->problemsOnly = ! $this->problemsOnly;

        return $this->move(0);
    }

    private function startSearch(): bool
    {
        $this->searching = true;

        return true;
    }

    private function copySelected(): bool
    {
        $row = $this->selected();
        if ($row !== null && $row['id'] !== '') {
            $this->copy = 'php artisan lens:context '.$row['id'];
            $this->flash = 'Copied: '.$this->copy;
        }

        return true;
    }

    private function type(string $key): bool
    {
        if (in_array($key, [Key::ENTER, "\r", Key::ESCAPE], true)) {
            $this->searching = false;
            $this->search = $key === Key::ESCAPE ? '' : $this->search;
        } elseif (in_array($key, [Key::BACKSPACE, Key::CTRL_H], true)) {
            $this->search = mb_substr($this->search, 0, -1);
        } elseif (preg_match('/^[^\x00-\x1F\x7F]+$/u', $key) === 1) {
            $this->search .= $key;
        }

        $this->cursor[$this->tab] = 0;

        return true;
    }
}
