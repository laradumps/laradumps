<?php

namespace LaraDumps\LaraDumps\Lens;

use Illuminate\Http\Request;
use LaraDumps\LaraDumpsCore\Actions\Config;
use Symfony\Component\HttpFoundation\Response;

final class LensController
{
    private const array ROUTES = [
        ['GET', '#^loader\.js$#', 'loader'],
        ['GET', '#^page\.js$#', 'pageScript'],
        ['GET', '#^livewire\.js$#', 'livewire'],
        ['GET', '#^inertia\.js$#', 'inertia'],
        ['GET', '#^app\.js$#', 'app'],
        ['GET', '#^tab$#', 'tab'],
        ['GET', '#^manifest\.webmanifest$#', 'manifest'],
        ['GET', '#^sw\.js$#', 'serviceWorker'],
        ['GET', '#^icon-(192|512)\.png$#', 'icon'],
        ['GET', '#^pages/([^/]+)$#', 'page'],
        ['GET', '#^pages/([^/]+)/records$#', 'records'],
        ['GET', '#^pages/([^/]+)/history$#', 'history'],
        ['DELETE', '#^pages/([^/]+)/history$#', 'clearHistory'],
        ['GET', '#^pages/([^/]+)/explain/([^/]+)/([^/]+)$#', 'explain'],
        ['GET', '#^pages/([^/]+)/flags$#', 'flags'],
        ['GET', '#^pages/([^/]+)/baselines$#', 'baselines'],
        ['POST', '#^pages/([^/]+)/baselines$#', 'saveBaseline'],
        ['PATCH', '#^pages/([^/]+)/baselines$#', 'renameBaseline'],
        ['DELETE', '#^pages/([^/]+)/baselines$#', 'removeBaseline'],
        ['GET', '#^pages/([^/]+)/compare/([^/]+)$#', 'compareMarkdown'],
        ['POST', '#^pages/([^/]+)/sync-config$#', 'syncConfig'],
        ['POST', '#^pages/([^/]+)/observers$#', 'updateObserver'],
        ['POST', '#^pages/([^/]+)/store$#', 'updateStore'],
        ['POST', '#^pages/([^/]+)/livewire-state$#', 'livewireState'],
        ['GET', '#^pages/([^/]+)/updates$#', 'updates'],
        ['POST', '#^pages/([^/]+)/updates$#', 'runUpdate'],
        ['GET', '#^pages/([^/]+)/updates/status$#', 'updateStatus'],
    ];

    public function handle(Request $request, string $path): Response
    {
        $method = $request->getMethod() === 'HEAD' ? 'GET' : $request->getMethod();

        foreach (self::ROUTES as [$verb, $pattern, $action]) {
            if ($verb !== $method || preg_match($pattern, $path, $match) !== 1) {
                continue;
            }

            return $this->dispatch($action, $request, array_slice($match, 1));
        }

        abort(404);
    }

    /** @param list<string> $args */
    private function dispatch(string $action, Request $request, array $args): Response
    {
        return match ($action) {
            'loader' => $this->loader(),
            'pageScript' => LensAssetResponder::script('page.js'),
            'livewire' => $this->livewire(),
            'inertia' => LensAssetResponder::script('inertia.js'),
            'app' => $this->app($request),
            'tab' => $this->tab($request),
            'manifest' => $this->manifest(),
            'serviceWorker' => $this->serviceWorker(),
            'icon' => $this->icon($args[0] ?? '192'),
            'page' => $this->page($request, $args[0] ?? ''),
            'records' => $this->records($request, $args[0] ?? ''),
            'history' => $this->history($request, $args[0] ?? ''),
            'clearHistory' => $this->clearHistory($request, $args[0] ?? ''),
            'explain' => $this->explain($request, $args[0] ?? '', $args[1] ?? '', $args[2] ?? ''),
            'flags' => $this->flags($request, $args[0] ?? ''),
            'baselines' => $this->baselines($request, $args[0] ?? ''),
            'saveBaseline' => $this->saveBaseline($request, $args[0] ?? ''),
            'renameBaseline' => $this->renameBaseline($request, $args[0] ?? ''),
            'removeBaseline' => $this->removeBaseline($request, $args[0] ?? ''),
            'compareMarkdown' => $this->compareMarkdown($request, $args[0] ?? '', $args[1] ?? ''),
            'syncConfig' => $this->syncConfig($request, $args[0] ?? ''),
            'updateObserver' => $this->updateObserver($request, $args[0] ?? ''),
            'updateStore' => $this->updateStore($request, $args[0] ?? ''),
            'livewireState' => $this->livewireState($request, $args[0] ?? ''),
            'updates' => $this->updates($request, $args[0] ?? ''),
            'runUpdate' => $this->runUpdate($request, $args[0] ?? ''),
            'updateStatus' => $this->updateStatus($request, $args[0] ?? ''),
            default => abort(404),
        };
    }

    public function loader(): Response
    {
        return LensAssetResponder::script('loader.js');
    }

    public function livewire(): Response
    {
        return LensAssetResponder::script('livewire.js');
    }

    public function app(Request $request): Response
    {
        return LensAssetResponder::app($request);
    }

    public function tab(Request $request): Response
    {
        return LensAssetResponder::tabFor($request);
    }

    public function manifest(): Response
    {
        return LensAssetResponder::manifest();
    }

    public function serviceWorker(): Response
    {
        return LensAssetResponder::serviceWorker();
    }

    public function icon(string $size): Response
    {
        return LensAssetResponder::icon($size);
    }

    public function page(Request $request, string $page): Response
    {
        $this->authorize($request, $page);

        LensStore::cleanupDue();

        LensTabs::adoptInto($request, $page);
        $since = $request->query('since');
        $data = LensStore::get($page, is_string($since) ? $since : null);
        if ($data === null) {
            abort(404);
        }

        $data = $this->enrichPageData($request, $data, is_string($since));

        return $this->json($request, $data);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function enrichPageData(Request $request, array $data, bool $isDelta): array
    {
        $slowQueryMs = Config::get('lens.slow_query_ms', 100);
        $data['slow_query_ms'] = is_numeric($slowQueryMs) && $slowQueryMs > 0 ? (int) $slowQueryMs : 100;

        if (! $isDelta) {
            $data['livewire'] = LensPlugins::isActive('livewire');
            $data['plugins'] = LensPluginCatalog::state();
            $data['observers'] = LensYamlObservers::state();
            $data['store'] = LensStoreMaintenance::usage();
            $data['config_diff'] = Config::pendingSync();
        }

        $data = $this->applyQueryParams($request, $data);

        if ($request->query('light') === '1') {
            $data['requests'] = LensHttpResponder::stripPayloads($data['requests'] ?? []);
            if (isset($data['backend'])) {
                $data['backend'] = LensHttpResponder::stripPayloads($data['backend']);
            }
        }

        return $data;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function applyQueryParams(Request $request, array $data): array
    {
        $jobs = $request->query('jobs');
        if (is_string($jobs) && $jobs !== '') {
            $data['job_updates'] = LensStore::jobUpdates(explode(',', $jobs));
        }

        if ($request->has('backend')) {
            $backend = $request->query('backend');
            $data['backend'] = LensStore::backend(is_string($backend) && $backend !== '' ? $backend : null);
        }

        return $data;
    }

    public function syncConfig(Request $request, string $page): Response
    {
        $this->authorize($request, $page);

        $changed = Config::sync();

        return $this->json($request, [
            'ok' => true,
            'changed' => $changed,
            'config_diff' => Config::pendingSync(),
        ]);
    }

    public function updateObserver(Request $request, string $page): Response
    {
        $this->authorize($request, $page);

        $error = LensYamlObservers::update($request->input('observer'), $request->input('enabled'));
        if ($error !== null) {
            return $this->json($request, ['error' => $error], 422);
        }

        return $this->json($request, [
            'ok' => true,
            'observers' => LensYamlObservers::state(),
            'livewire' => LensPlugins::isActive('livewire'),
            'plugins' => LensPluginCatalog::state(),
        ]);
    }

    public function updateStore(Request $request, string $page): Response
    {
        $this->authorize($request, $page);

        [$status, $body] = LensStoreMaintenance::update($request->input('limit_mb'));

        return $this->json($request, $body, $status);
    }

    public function updates(Request $request, string $page): Response
    {
        $this->authorize($request, $page);

        return $this->json($request, LensUpdates::check($request->boolean('fresh')));
    }

    public function runUpdate(Request $request, string $page): Response
    {
        $this->authorize($request, $page);

        return $this->json($request, LensUpdateRunner::run());
    }

    public function updateStatus(Request $request, string $page): Response
    {
        $this->authorize($request, $page);

        return $this->json($request, LensUpdateRunner::status());
    }

    public function records(Request $request, string $page): Response
    {
        $this->authorize($request, $page);

        $ids = array_slice(explode(',', (string) $request->query('ids')), 0, 50);
        $data = LensStore::get($page);
        abort_if($data === null, 404);

        $all = array_merge($data['requests'], LensStore::backend());
        $found = array_values(array_filter($all, fn (array $record): bool => in_array($record['id'] ?? null, $ids, true)));

        return $this->json($request, ['requests' => [...$found, ...LensHistory::lookup(array_values(array_diff($ids, array_column($found, 'id'))))]]);
    }

    public function history(Request $request, string $page): Response
    {
        $this->authorize($request, $page);
        abort_unless(LensHistory::enabled(), 404);

        return $this->json($request, ['requests' => LensHistory::search(LensHistory::filters($request))]);
    }

    public function clearHistory(Request $request, string $page): Response
    {
        $this->authorize($request, $page);
        abort_unless(LensHistory::enabled(), 404);
        LensHistory::clear();

        return $this->json($request, ['requests' => []]);
    }

    public function explain(Request $request, string $page, string $record, string $payload): Response
    {
        $this->authorize($request, $page);

        $query = null;
        foreach ([...LensStore::get($page)['requests'] ?? [], ...LensStore::jobRecords($page)] as $stored) {
            if (($stored['id'] ?? null) === $record) {
                $query = LensInspector::queryBody($stored, $payload) ?? $query;
            }
        }

        abort_if($query === null || trim(LensInspector::sqlOf($query)) === '', 404);

        $result = LensInspector::explainRows($query);

        return $this->json($request, $result, isset($result['error']) ? 422 : 200);
    }

    public function flags(Request $request, string $page): Response
    {
        $this->authorize($request, $page);

        return $this->json($request, ['flags' => LensFlags::catalog()]);
    }

    public function baselines(Request $request, string $page): Response
    {
        $this->authorize($request, $page);

        return $this->json($request, ['baselines' => array_values(LensBaselines::all())]);
    }

    public function saveBaseline(Request $request, string $page): Response
    {
        $this->authorize($request, $page);

        $record = $this->storedRecord($page, $this->text($request->input('record')));
        abort_if($record === null, 404);

        $baseline = LensBaselines::save($record, $this->baselineName($request->input('name'), $record));
        if ($baseline === null) {
            return $this->json($request, ['error' => 'Only a request with a route can be a baseline.'], 422);
        }

        return $this->json($request, ['baseline' => $baseline, 'baselines' => array_values(LensBaselines::all())]);
    }

    public function renameBaseline(Request $request, string $page): Response
    {
        $this->authorize($request, $page);

        LensBaselines::rename($this->text($request->input('key')), $this->baselineName($request->input('name'), []));

        return $this->json($request, ['baselines' => array_values(LensBaselines::all())]);
    }

    public function removeBaseline(Request $request, string $page): Response
    {
        $this->authorize($request, $page);

        LensBaselines::remove($this->text($request->query('key')));

        return $this->json($request, ['baselines' => array_values(LensBaselines::all())]);
    }

    public function livewireState(Request $request, string $page): Response
    {
        $this->authorize($request, $page);
        abort_unless(app()->environment('local'), 404);

        $record = $this->text($request->input('record'));
        abort_if($this->storedRecord($page, $record) === null, 404);

        abort_unless(LensLivewireState::save($page, $record, $this->text($request->input('component')), $this->text($request->input('name')), $request->input('state')), 413);

        return $this->json($request, ['saved' => true]);
    }

    public function compareMarkdown(Request $request, string $page, string $record): Response
    {
        $this->authorize($request, $page);

        $stored = $this->storedRecord($page, $record);
        $key = $stored === null ? null : LensBaselines::keyOf($stored);
        $baseline = $key === null ? null : (LensBaselines::all()[$key] ?? null);
        abort_if($stored === null || $baseline === null, 404);

        return $this->json($request, ['markdown' => LensCompare::markdown(LensCompare::compare($baseline, LensBaselines::snapshot($stored)), $stored)]);
    }

    /** @return null|array<string, mixed> */
    private function storedRecord(string $page, string $id): ?array
    {
        foreach (LensStore::get($page)['requests'] ?? [] as $stored) {
            if (($stored['id'] ?? null) === $id) {
                return $stored;
            }
        }

        return null;
    }

    /** @param array<string, mixed> $record */
    private function baselineName(mixed $name, array $record): string
    {
        $name = is_string($name) ? trim($name) : '';
        if ($name === '') {
            $git = is_array($record['git'] ?? null) ? $record['git'] : [];
            $name = is_string($git['branch'] ?? null) ? $git['branch'] : 'baseline';
        }

        return mb_substr($name, 0, 60);
    }

    private function text(mixed $value): string
    {
        return is_string($value) ? $value : '';
    }

    /** @param array<string, mixed> $data */
    private function json(Request $request, array $data, int $status = 200): Response
    {
        return LensHttpResponder::json($request, $data, $status);
    }

    private function authorize(Request $request, string $page): void
    {
        LensHttpResponder::authorize($request, $page);
    }
}
