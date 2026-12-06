<?php

namespace LaraDumps\LaraDumps\Profile\Collectors;

use Illuminate\Support\Facades\Event;
use LaraDumps\LaraDumps\Profile\{ProfileManager, Tracing\ProfileSpan};

class ViewCollector
{
    /** @var array<string, ProfileSpan[]> */
    private array $viewStack = [];

    public function __construct(
        private readonly ProfileManager $manager
    ) {}

    public function register(): void
    {
        Event::listen('composing: *', function (string $eventName, array $payload): void {
            $this->handleComposing($payload);
        });

        Event::listen('creating: *', function (string $eventName, array $payload): void {
            $this->handleCreating($payload);
        });
    }

    private function handleComposing(array $payload): void
    {
        if (! $this->manager->isActive()) {
            return;
        }

        if (! $this->manager->shouldCapture('views')) {
            return;
        }

        $view = $payload[0] ?? null;
        if (! $view) {
            return;
        }

        $viewName = $view->getName();
        $viewPath = $view->getPath();

        $shortPath = $this->getShortPath($viewPath);
        $name = $shortPath ?? $viewName;

        $metadata = [
            'view' => $viewName,
            'path' => $viewPath,
            'data_keys' => array_keys($view->getData()),
        ];

        $span = $this->manager->tracer()?->beginSpan('view', $name, $metadata);

        if ($span instanceof ProfileSpan) {
            $this->viewStack[$viewName][] = $span;
        }
    }

    private function handleCreating(array $payload): void
    {
        if (! $this->manager->isActive()) {
            return;
        }

        $view = $payload[0] ?? null;
        if (! $view) {
            return;
        }

        $viewName = $view->getName();

        if (isset($this->viewStack[$viewName]) && $this->viewStack[$viewName] !== []) {
            $span = array_pop($this->viewStack[$viewName]);
            $this->manager->tracer()?->endSpan($span);

            if ($this->viewStack[$viewName] === []) {
                unset($this->viewStack[$viewName]);
            }
        }
    }

    private function getShortPath(?string $path): ?string
    {
        if ($path === null || $path === '') {
            return null;
        }

        if (str_contains($path, 'views/')) {
            $parts = explode('views/', $path);

            return end($parts);
        }

        return basename($path);
    }
}
