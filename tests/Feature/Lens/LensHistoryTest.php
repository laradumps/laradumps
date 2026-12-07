<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Config as LaravelConfig;
use LaraDumps\LaraDumps\Lens\{Lens, LensHistory, LensMiddleware, LensStore, LensStoreMaintenance};
use Symfony\Component\HttpFoundation\JsonResponse;

beforeEach(function () {
    LaravelConfig::set('app.key', 'base64:J25zZWRlc2VjdXJlMTIzNDU2Nzg5MDEyMzQ1Njc4OTA=');
    $this->tempDir = sys_get_temp_dir().'/laradumps_lens_history_'.bin2hex(random_bytes(6));
    @mkdir($this->tempDir, 0700, true);
    LensStore::setStorageDir($this->tempDir);
});

afterEach(function () {
    array_map('unlink', glob($this->tempDir.'/*') ?: []);
    @rmdir($this->tempDir);
    LensStore::setStorageDir(null);
    Lens::resetEnabledCache();
});

function historyRecord(string $id, string $path, int $status, float $at, string $route = 'orders.index'): array
{
    return ['id' => $id, 'kind' => 'api', 'method' => 'GET', 'path' => $path, 'route' => $route, 'status' => $status, 'duration_ms' => 1, 'started_at' => $at, 'payloads' => [['type' => 'query']], 'dropped' => 0];
}

it('finds past requests by route, status and time, newest first and without payloads', function () {
    LensHistory::append(historyRecord('a1', '/api/orders', 200, 100));
    LensHistory::append(historyRecord('a2', '/api/orders/7', 404, 200));
    LensHistory::append(historyRecord('a3', '/api/users', 500, 300, 'users.index'));

    expect(array_column(LensHistory::search([]), 'id'))->toBe(['a3', 'a2', 'a1'])
        ->and(array_column(LensHistory::search(['text' => 'ORDERS']), 'id'))->toBe(['a2', 'a1'])
        ->and(array_column(LensHistory::search(['text' => 'users.index']), 'id'))->toBe(['a3'])
        ->and(array_column(LensHistory::search(['status' => '4']), 'id'))->toBe(['a2'])
        ->and(array_column(LensHistory::search(['status' => '500']), 'id'))->toBe(['a3'])
        ->and(array_column(LensHistory::search(['from' => 150, 'to' => 250]), 'id'))->toBe(['a2'])
        ->and(LensHistory::search([])[0])->not->toHaveKey('payloads')
        ->and(LensHistory::find(['a1', 'missing'])[0]['payloads'])->toHaveCount(1);
});

it('keeps the history when page files expire', function () {
    LensHistory::append(historyRecord('old', '/api/orders', 200, 1));
    touch(LensHistory::file(), time() - 3600);
    LensStore::cleanup();

    expect(LensHistory::find(['old']))->toHaveCount(1);
});

it('records every request the middleware stores', function () {
    $middleware = new LensMiddleware();
    $request = Request::create('http://localhost/api/orders', 'GET');
    $response = $middleware->handle($request, fn () => new JsonResponse(['ok' => true]));
    $middleware->terminate($request, $response);
    app()->terminate();

    expect(LensHistory::search(['text' => '/api/orders']))->toHaveCount(1);
});

it('drops requests older than the cutoff and keeps the rest', function () {
    LensHistory::append(historyRecord('old1', '/api/orders', 200, 100));
    LensHistory::append(historyRecord('old2', '/api/orders', 200, 200));
    LensHistory::append(historyRecord('new', '/api/orders', 200, 300));

    LensStoreMaintenance::dropHistoryOlderThan(250);
    expect(array_column(LensHistory::search([]), 'id'))->toBe(['new']);

    LensStoreMaintenance::dropHistoryOlderThan(250);
    expect(array_column(LensHistory::search([]), 'id'))->toBe(['new']);
});

it('prunes requests older than a week when the store cleans up', function () {
    LensHistory::append(historyRecord('stale', '/api/orders', 200, time() - LensHistory::MAX_AGE_SECONDS - 60));
    LensHistory::append(historyRecord('fresh', '/api/orders', 200, time()));

    LensStore::cleanupDue();

    expect(array_column(LensHistory::search([]), 'id'))->toBe(['fresh']);
});
