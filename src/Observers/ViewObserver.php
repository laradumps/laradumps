<?php

namespace LaraDumps\LaraDumps\Observers;

use Illuminate\Support\Facades\View;
use Illuminate\View\View as IlluminateView;
use LaraDumps\LaraDumps\Lens\Lens;
use LaraDumps\LaraDumpsCore\Actions\Config;

class ViewObserver extends BaseObserver
{
    private const int MAX_VIEWS = 100;

    private ?string $enabledForRequest = null;

    private bool $enabledCache = false;

    private bool $vendorCache = false;

    private int $recorded = 0;

    private ?int $startedHr = null;

    public function register(): void
    {
        View::composer('*', $this->recordView(...));
    }

    private function recordView(IlluminateView $view): void
    {
        if (! $this->shouldRecord()) {
            return;
        }

        $path = str_replace(base_path().DIRECTORY_SEPARATOR, '', $view->getPath());
        $normalized = str_replace('\\', '/', $path);
        $isVendor = str_starts_with($normalized, 'vendor/') || str_contains($normalized, '/vendor/');

        if (($isVendor && ! $this->vendorCache) || $this->recorded >= self::MAX_VIEWS) {
            return;
        }

        $this->recorded++;
        $ms = $this->startedHr !== null ? round((hrtime(true) - $this->startedHr) / 1e6, 2) : null;
        $dataKeys = array_values(array_diff(array_keys($view->getData()), ['__env', 'app', 'errors']));

        Lens::screen('views', 'Views', 'eye')
            ->row(
                cells: [$view->name(), $normalized],
                detail: $dataKeys === [] ? null : ['data_keys' => $dataKeys],
                badge: $isVendor || str_starts_with($view->name(), 'livewire.') ? 'info' : null,
                duration: $ms,
                at: Lens::sinceOriginMs(),
                columns: ['View', 'Path'],
            );
    }

    private function shouldRecord(): bool
    {
        $requestId = Lens::requestId();
        if ($requestId === null || ! Lens::recordsTab('screen:views')) {
            return false;
        }

        if ($this->enabledForRequest !== $requestId) {
            $this->enabledForRequest = $requestId;
            $this->enabledCache = Config::lensObserver('views');
            $viewsConfig = Config::get('lens.observers.views', false);
            $this->vendorCache = (is_array($viewsConfig) && boolval($viewsConfig['vendor'] ?? false))
                || Lens::viewsVendor();
            $this->recorded = 0;
            $this->startedHr = hrtime(true);
        }

        return $this->enabledCache;
    }
}
