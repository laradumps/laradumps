<?php

namespace LaraDumps\LaraDumps\Lens;

use Illuminate\Http\Request;
use LaraDumps\LaraDumpsCore\Actions\Config;
use Symfony\Component\HttpFoundation\Response;

final class LensController
{
    public function handle(Request $request, string $path): Response
    {
        $method = $request->getMethod() === 'HEAD' ? 'GET' : $request->getMethod();

        if (str_starts_with($path, 'pages/')) {
            [, $page, $action] = explode('/', $path, 3) + ['', '', ''];
            LensHttpResponder::authorize($request, $page);

            return $this->pageAction($request, $page, $method.' '.$action);
        }

        return match ($method.' '.$path) {
            'GET loader.js', 'GET page.js', 'GET livewire.js', 'GET inertia.js' => LensAssetResponder::script($path),
            'GET app.js' => LensAssetResponder::app($request),
            'GET tab' => LensAssetResponder::tabFor($request),
            'GET manifest.webmanifest' => LensAssetResponder::manifest(),
            'GET sw.js' => LensAssetResponder::serviceWorker(),
            'GET icon-192.png' => LensAssetResponder::icon('192'),
            'GET icon-512.png' => LensAssetResponder::icon('512'),
            default => abort(404),
        };
    }

    private function pageAction(Request $request, string $page, string $action): Response
    {
        return match ($action) {
            'GET ' => $this->page($request, $page),
            'GET records' => $this->records($request, $page),
            'GET history' => $this->history($request),
            'DELETE history' => $this->clearHistory($request),
            'GET flags' => $this->json($request, ['flags' => LensFlags::catalog()]),
            'GET baselines' => $this->baselines($request),
            'POST baselines' => $this->saveBaseline($request, $page),
            'PATCH baselines' => $this->renameBaseline($request),
            'DELETE baselines' => $this->removeBaseline($request),
            'POST sync-config' => $this->syncConfig($request),
            'POST observers' => $this->updateObserver($request),
            'POST store' => $this->updateStore($request),
            'POST livewire-state' => $this->livewireState($request, $page),
            'GET updates' => $this->json($request, LensUpdates::check($request->boolean('fresh'))),
            'POST updates' => $this->json($request, LensUpdateRunner::run()),
            'GET updates/status' => $this->json($request, LensUpdateRunner::status()),
            default => $this->recordAction($request, $page, $action),
        };
    }

    private function recordAction(Request $request, string $page, string $action): Response
    {
        if (preg_match('#^GET explain/([^/]+)/([^/]+)$#D', $action, $match) === 1) {
            return $this->explain($request, $page, $match[1], $match[2]);
        }

        if (preg_match('#^GET compare/([^/]+)$#D', $action, $match) === 1) {
            return $this->compareMarkdown($request, $page, $match[1]);
        }

        abort(404);
    }

    private function page(Request $request, string $page): Response
    {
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

    private function syncConfig(Request $request): Response
    {
        $changed = Config::sync();

        return $this->json($request, [
            'ok' => true,
            'changed' => $changed,
            'config_diff' => Config::pendingSync(),
        ]);
    }

    private function updateObserver(Request $request): Response
    {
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

    private function updateStore(Request $request): Response
    {
        [$status, $body] = LensStoreMaintenance::update($request->input('limit_mb'));

        return $this->json($request, $body, $status);
    }

    private function records(Request $request, string $page): Response
    {
        $ids = array_slice(explode(',', (string) $request->query('ids')), 0, 50);
        $data = LensStore::get($page);
        abort_if($data === null, 404);

        $all = array_merge($data['requests'], LensStore::backend());
        $found = array_values(array_filter($all, fn (array $record): bool => in_array($record['id'] ?? null, $ids, true)));

        return $this->json($request, ['requests' => [...$found, ...LensHistory::lookup(array_values(array_diff($ids, array_column($found, 'id'))))]]);
    }

    private function history(Request $request): Response
    {
        abort_unless(LensHistory::enabled(), 404);

        return $this->json($request, ['requests' => LensHistory::search(LensHistory::filters($request))]);
    }

    private function clearHistory(Request $request): Response
    {
        abort_unless(LensHistory::enabled(), 404);
        LensHistory::clear();

        return $this->json($request, ['requests' => []]);
    }

    private function explain(Request $request, string $page, string $record, string $payload): Response
    {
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

    private function baselines(Request $request): Response
    {
        return $this->json($request, ['baselines' => array_values(LensBaselines::all())]);
    }

    private function saveBaseline(Request $request, string $page): Response
    {
        $record = $this->storedRecord($page, $this->text($request->input('record')));
        abort_if($record === null, 404);

        $baseline = LensBaselines::save($record, $this->baselineName($request->input('name'), $record));
        if ($baseline === null) {
            return $this->json($request, ['error' => 'Only a request with a route can be a baseline.'], 422);
        }

        return $this->json($request, ['baseline' => $baseline, 'baselines' => array_values(LensBaselines::all())]);
    }

    private function renameBaseline(Request $request): Response
    {
        LensBaselines::rename($this->text($request->input('key')), $this->baselineName($request->input('name'), []));

        return $this->json($request, ['baselines' => array_values(LensBaselines::all())]);
    }

    private function removeBaseline(Request $request): Response
    {
        LensBaselines::remove($this->text($request->query('key')));

        return $this->json($request, ['baselines' => array_values(LensBaselines::all())]);
    }

    private function livewireState(Request $request, string $page): Response
    {
        abort_unless(app()->environment('local'), 404);

        $record = $this->text($request->input('record'));
        abort_if($this->storedRecord($page, $record) === null, 404);

        abort_unless(LensLivewireState::save($page, $record, $this->text($request->input('component')), $this->text($request->input('name')), $request->input('state')), 413);

        return $this->json($request, ['saved' => true]);
    }

    private function compareMarkdown(Request $request, string $page, string $record): Response
    {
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
}
