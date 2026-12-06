<?php

namespace LaraDumps\LaraDumps\Observers;

use Illuminate\Support\Facades\Event;
use LaraDumps\LaraDumps\Lens\{Lens, LensScreen};
use LaraDumps\LaraDumpsCore\Actions\Config;

class HydrationObserver extends BaseObserver
{
    private const int WARNING_THRESHOLD = 100;

    private ?string $enabledForRequest = null;

    private bool $enabledCache = false;

    /** @var array<string, array{retrieved: int, created: int, updated: int, deleted: int}> */
    private array $counts = [];

    private ?string $countsRequest = null;

    public function register(): void
    {
        foreach (['retrieved', 'created', 'updated', 'deleted'] as $action) {
            Event::listen("eloquent.{$action}:*", $this->timed(fn (string $event, array $data) => $this->recordModelAction($action, $data)));
        }

        Lens::extend('models', fn (LensScreen $screen) => $this->buildModelsScreen($screen));
    }

    private function recordModelAction(string $action, array $data): void
    {
        if (! $this->shouldRecord()) {
            return;
        }

        $model = $data[0] ?? null;
        if (! is_object($model)) {
            return;
        }

        $class = $model::class;
        $counts = $this->counts[$class] ?? ['retrieved' => 0, 'created' => 0, 'updated' => 0, 'deleted' => 0];
        $counts[$action] = ($counts[$action] ?? 0) + 1;
        $this->counts[$class] = [
            'retrieved' => $counts['retrieved'],
            'created' => $counts['created'],
            'updated' => $counts['updated'],
            'deleted' => $counts['deleted'],
        ];
    }

    private function buildModelsScreen(LensScreen $screen): void
    {
        $requestId = Lens::requestId();
        if ($requestId === null || $this->countsRequest !== $requestId || $this->counts === []) {
            return;
        }

        uasort($this->counts, fn (array $a, array $b): int => array_sum($b) <=> array_sum($a));
        $totals = $this->totals();

        $screen->label('Models')
            ->icon('layers')
            ->group('queries')
            ->kv([
                'Retrieved' => $totals['retrieved'],
                'Created' => $totals['created'],
                'Updated' => $totals['updated'],
                'Deleted' => $totals['deleted'],
                'Model Classes' => count($this->counts),
            ], 'Summary');

        $rows = [];
        foreach ($this->counts as $class => $row) {
            $total = array_sum($row);
            $rows[] = [
                'cells' => [$class, $row['retrieved'], $row['created'], $row['updated'], $row['deleted'], $total],
                'badge' => $row['retrieved'] >= self::WARNING_THRESHOLD ? 'warning' : ($total >= 25 ? 'info' : null),
            ];
        }

        $screen->table('Eloquent Activity', ['Model', 'Retrieved', 'Created', 'Updated', 'Deleted', 'Total'], $rows);
    }

    /** @return array{retrieved: int, created: int, updated: int, deleted: int} */
    private function totals(): array
    {
        $totals = ['retrieved' => 0, 'created' => 0, 'updated' => 0, 'deleted' => 0];

        foreach ($this->counts as $row) {
            $totals['retrieved'] += $row['retrieved'];
            $totals['created'] += $row['created'];
            $totals['updated'] += $row['updated'];
            $totals['deleted'] += $row['deleted'];
        }

        return $totals;
    }

    private function shouldRecord(): bool
    {
        $requestId = Lens::requestId();
        if ($requestId === null || ! Lens::recordsTab('screen:models')) {
            return false;
        }

        if ($this->enabledForRequest !== $requestId) {
            $this->enabledForRequest = $requestId;
            $this->enabledCache = Config::lensObserver('eloquent');
            $this->counts = [];
            $this->countsRequest = $requestId;
        }

        return $this->enabledCache;
    }
}
