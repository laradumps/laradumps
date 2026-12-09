<?php

namespace LaraDumps\LaraDumps\Lens;

use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class LensScreen
{
    /** @var list<array<string, mixed>> */
    private array $blocks = [];

    private ?int $defaultTableIndex = null;

    private ?string $group = null;

    public function __construct(
        private readonly string $id,
        private string $label = '',
        private ?string $icon = null,
    ) {
        if ($this->label === '') {
            $this->label = ucfirst(str_replace(['_', '-'], ' ', $this->id));
        }
    }

    /** @api */
    public function request(): ?Request
    {
        return LensScreens::request();
    }

    /** @api */
    public function response(): ?Response
    {
        return LensScreens::response();
    }

    /** @api */
    public function id(): string
    {
        return $this->id;
    }

    public function label(string $label): self
    {
        $this->label = $label;

        return $this;
    }

    public function icon(?string $icon): self
    {
        $this->icon = $icon;

        return $this;
    }

    public function group(?string $group): self
    {
        $this->group = $group;

        return $this;
    }

    /** @api */
    public function pinned(bool $pinned = true): self
    {
        $this->group = $pinned ? 'standalone' : null;

        return $this;
    }

    /**
     * Key-value grid block.
     *
     * @param  array<string, mixed>  $items
     */
    public function kv(array $items, ?string $title = null): self
    {
        $rows = [];
        foreach ($items as $key => $value) {
            $rows[] = [
                'key' => $key,
                'value' => LensScreenFormatter::scalarOrTree($value),
            ];
        }

        if ($rows !== []) {
            $this->blocks[] = [
                'kind' => 'kv',
                'title' => $title,
                'items' => $rows,
            ];
        }

        return $this;
    }

    /**
     * Table block with optional per-row badge, duration and expandable detail.
     *
     * @param  list<string>  $columns
     * @param  list<array<string, mixed>|list<mixed>>  $rows
     */
    public function table(string $title, array $columns, array $rows = []): self
    {
        $normalized = [];
        foreach ($rows as $row) {
            $normalized[] = LensScreenFormatter::normalizeRow($row);
        }

        $this->blocks[] = [
            'kind' => 'table',
            'title' => $title,
            'columns' => $columns,
            'rows' => $normalized,
        ];

        return $this;
    }

    /**
     * Appends a row to the default table (creating one on first call).
     *
     * @param  list<mixed>  $cells
     * @param  list<string>|null  $columns
     */
    public function row(array $cells, mixed $detail = null, ?string $badge = null, ?float $duration = null, ?array $columns = null, ?float $at = null): self
    {
        if ($this->defaultTableIndex === null) {
            $this->blocks[] = [
                'kind' => 'table',
                'title' => null,
                'columns' => $columns ?? [],
                'rows' => [],
            ];
            $this->defaultTableIndex = count($this->blocks) - 1;
        } elseif ($columns !== null && $this->blocks[$this->defaultTableIndex]['columns'] === []) {
            $this->blocks[$this->defaultTableIndex]['columns'] = $columns;
        }

        $tableBlock = $this->blocks[$this->defaultTableIndex];
        $rows = is_array($tableBlock['rows'] ?? null) ? $tableBlock['rows'] : [];
        $rows[] = LensScreenFormatter::normalizeRow([
            'cells' => $cells,
            'detail' => $detail,
            'badge' => $badge,
            'duration' => $duration,
            'at' => $at,
        ]);
        $tableBlock['rows'] = $rows;
        $this->blocks[$this->defaultTableIndex] = $tableBlock;

        return $this;
    }

    /**
     * Chronological timeline list.
     *
     * @api
     *
     * @param  list<array{label: string, tag?: ?string, badge?: ?string, ms?: ?float, at?: ?float, detail?: mixed}>  $entries
     */
    public function timeline(string $title, array $entries): self
    {
        $rows = [];
        foreach ($entries as $entry) {
            $rows[] = [
                'label' => $entry['label'],
                'tag' => $entry['tag'] ?? null,
                'badge' => LensScreenFormatter::badge($entry['badge'] ?? null),
                'ms' => isset($entry['ms']) ? round($entry['ms'], 2) : null,
                'at' => $entry['at'] ?? null,
                'detail' => isset($entry['detail']) ? LensScreenFormatter::scalarOrTree($entry['detail']) : null,
            ];
        }

        if ($rows !== []) {
            $this->blocks[] = [
                'kind' => 'timeline',
                'title' => $title,
                'entries' => $rows,
            ];
        }

        return $this;
    }

    /**
     * @api
     *
     * @param  array<string, string|array{label: string, format?: string}>  $columns
     */
    public function live(string $title, string $event, ?string $path = null, array $columns = [], ?string $request = null): self
    {
        $normalized = [];
        foreach ($columns as $key => $column) {
            $normalized[] = is_array($column)
                ? ['key' => $key, 'label' => $column['label'], 'format' => $column['format'] ?? null]
                : ['key' => $key, 'label' => $column, 'format' => null];
        }

        $this->blocks[] = [
            'kind' => 'live',
            'title' => $title,
            'event' => $event,
            'path' => $path,
            'columns' => $normalized,
            'request' => $request,
        ];

        return $this;
    }

    /**
     * Arbitrary value rendered with DumpTree.
     */
    public function dump(string $title, mixed $value): self
    {
        $this->blocks[] = [
            'kind' => 'tree',
            'title' => $title,
            'value' => LensScreenFormatter::tree($value),
        ];

        return $this;
    }

    public function isEmpty(): bool
    {
        foreach ($this->blocks as $block) {
            if (($block['kind'] ?? '') === 'table' && ($block['rows'] ?? []) === []) {
                continue;
            }

            return false;
        }

        return true;
    }

    public function itemCount(): int
    {
        $count = 0;

        foreach ($this->blocks as $block) {
            $count += LensScreenFormatter::blockItemCount($block);
        }

        return $count;
    }

    /** @return array{id: string, label: string, icon: ?string, group: ?string, count: int, blocks: list<array<string, mixed>>} */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'label' => $this->label,
            'icon' => $this->icon,
            'group' => $this->group,
            'count' => $this->itemCount(),
            'blocks' => $this->blocks,
        ];
    }
}
