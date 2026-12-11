<?php

use LaraDumps\LaraDumps\Lens\{LensStore, LensStoreMaintenance};

beforeEach(function () {
    $this->tempDir = sys_get_temp_dir().'/laradumps_lens_test_'.bin2hex(random_bytes(6));
    @mkdir($this->tempDir, 0700, true);
    LensStore::setStorageDir($this->tempDir);
});

afterEach(function () {
    if (is_dir($this->tempDir)) {
        $files = scandir($this->tempDir) ?: [];
        foreach ($files as $file) {
            if ($file !== '.' && $file !== '..') {
                @unlink($this->tempDir.'/'.$file);
            }
        }
        @rmdir($this->tempDir);
    }
    LensStore::setStorageDir(null);
});

it('appends records and retrieves them with cursor and truncated false', function () {
    $page = bin2hex(random_bytes(16));
    $record = [
        'id' => '0123456789abcdef',
        'kind' => 'page',
        'method' => 'GET',
        'path' => '/dashboard',
        'route' => 'dashboard',
        'status' => 200,
        'duration_ms' => 12.5,
        'started_at' => microtime(true),
        'payloads' => [['id' => 'p1', 'type' => 'dump', 'content' => 'hello']],
        'dropped' => 0,
    ];

    LensStore::append($page, $record);

    $result = LensStore::get($page);
    expect($result)->not->toBeNull()
        ->and($result['page'])->toBe($page)
        ->and($result['requests'])->toHaveCount(1)
        ->and($result['cursor'])->toBe((string) filesize(LensStore::filePath($page)))
        ->and($result['truncated'])->toBeFalse();
});

it('shortens payloads over 256 KB and keeps their identity', function () {
    $page = bin2hex(random_bytes(16));
    $largeString = str_repeat('A', 300 * 1024); // 300 KB
    $record = [
        'id' => 'rec_large',
        'kind' => 'page',
        'method' => 'GET',
        'path' => '/',
        'route' => null,
        'status' => 200,
        'duration_ms' => 5.0,
        'started_at' => microtime(true),
        'payloads' => [
            ['id' => 'p_small', 'type' => 'dump', 'content' => 'small'],
            ['id' => 'p_large', 'type' => 'dump', 'label' => 'big', 'content' => $largeString],
        ],
        'dropped' => 0,
    ];

    LensStore::append($page, $record);

    $result = LensStore::get($page);
    $payloads = $result['requests'][0]['payloads'];

    expect($payloads)->toHaveCount(2)
        ->and($payloads[0]['content'])->toBe('small')
        ->and($payloads[1]['truncated'])->toBeTrue()
        ->and($payloads[1]['id'])->toBe('p_large')
        ->and($payloads[1]['label'])->toBe('big')
        ->and(strlen($payloads[1]['content']))->toBe(4096);
});

it('stops appending once the page file reaches MAX_PAGE_BYTES and marks truncated', function () {
    $page = bin2hex(random_bytes(16));
    file_put_contents(LensStore::filePath($page), str_repeat('x', LensStore::MAX_PAGE_BYTES - 1)."\n");

    LensStore::append($page, [
        'id' => 'rec_late',
        'kind' => 'ajax',
        'method' => 'GET',
        'path' => '/late',
        'route' => null,
        'status' => 200,
        'duration_ms' => 1.0,
        'started_at' => microtime(true),
        'payloads' => [],
        'dropped' => 0,
    ]);

    $result = LensStore::get($page);
    LensStore::append($page, ['id' => 'rec_later', 'payloads' => []]);

    $result = LensStore::get($page);
    expect($result['requests'])->toBe([['id' => 'limit-'.$page, 'kind' => 'limit', 'payloads' => [], 'summary' => ['limit' => 'page_bytes']]])
        ->and($result['truncated'])->toBeTrue();
});

it('reads only what was appended after the cursor', function () {
    $page = bin2hex(random_bytes(16));

    for ($i = 1; $i <= 3; $i++) {
        LensStore::append($page, [
            'id' => "rec_$i",
            'kind' => 'ajax',
            'method' => 'GET',
            'path' => "/$i",
            'route' => null,
            'status' => 200,
            'duration_ms' => 1.0,
            'started_at' => microtime(true),
            'payloads' => [],
            'dropped' => 0,
        ]);
    }

    $all = LensStore::get($page);
    expect($all['requests'])->toHaveCount(3);

    expect(LensStore::get($page, $all['cursor'])['requests'])->toBe([]);
    expect($all)->toHaveKeys(['project', 'laravel'])
        ->and(LensStore::get($page, $all['cursor']))->not->toHaveKey('project')->not->toHaveKey('laravel');

    LensStore::append($page, [
        'id' => 'rec_4',
        'kind' => 'ajax',
        'method' => 'GET',
        'path' => '/4',
        'route' => null,
        'status' => 200,
        'duration_ms' => 1.0,
        'started_at' => microtime(true),
        'payloads' => [],
        'dropped' => 0,
    ]);
    file_put_contents(LensStore::filePath($page), '{"id":"half', FILE_APPEND);

    $next = LensStore::get($page, $all['cursor']);
    expect(array_column($next['requests'], 'id'))->toBe(['rec_4'])
        ->and((int) $next['cursor'])->toBe(filesize(LensStore::filePath($page)) - strlen('{"id":"half'))
        ->and(LensStore::get($page, 'not-an-offset')['requests'])->toHaveCount(4);
});

it('cleans up files older than TTL (10 minutes)', function () {
    $oldFile = $this->tempDir.'/'.bin2hex(random_bytes(16)).'.jsonl';
    file_put_contents($oldFile, "{}\n");
    touch($oldFile, time() - (11 * 60));

    $newFile = $this->tempDir.'/'.bin2hex(random_bytes(16)).'.jsonl';
    file_put_contents($newFile, "{}\n");

    LensStore::cleanup();

    expect(file_exists($oldFile))->toBeFalse()
        ->and(file_exists($newFile))->toBeTrue();
});

it('cleans up at most once per TTL, whoever asks first', function () {
    $oldFile = $this->tempDir.'/'.bin2hex(random_bytes(16)).'.jsonl';
    file_put_contents($oldFile, "{}\n");
    touch($oldFile, time() - (11 * 60));

    LensStore::cleanupDue();
    expect(file_exists($oldFile))->toBeFalse();

    file_put_contents($oldFile, "{}\n");
    touch($oldFile, time() - (11 * 60));
    LensStore::cleanupDue();
    expect(file_exists($oldFile))->toBeTrue();

    touch($this->tempDir.'/.cleanup', time() - (11 * 60));
    LensStore::cleanupDue();
    expect(file_exists($oldFile))->toBeFalse();
});

it('drops the oldest store files once the store passes its byte budget', function () {
    $files = [];
    foreach ([300, 200, 100] as $age) {
        $file = $this->tempDir.'/'.bin2hex(random_bytes(16)).'.jsonl';
        file_put_contents($file, str_repeat('x', 1000));
        touch($file, time() - $age);
        $files[] = $file;
    }
    file_put_contents($this->tempDir.'/history.ndjson', str_repeat('x', 5000));

    LensStoreMaintenance::enforceBudget(2500);

    expect(file_exists($files[0]))->toBeFalse()
        ->and(file_exists($files[1]))->toBeTrue()
        ->and(file_exists($files[2]))->toBeTrue()
        ->and(file_exists($this->tempDir.'/history.ndjson'))->toBeTrue();
});

it('checks the byte budget at most every 30 seconds', function () {
    $file = $this->tempDir.'/'.bin2hex(random_bytes(16)).'.jsonl';
    file_put_contents($file, str_repeat('x', LensStore::STORE_MB * 1048576 + 1));
    touch($this->tempDir.'/.budget');

    LensStore::cleanupDue();
    expect(file_exists($file))->toBeTrue();

    touch($this->tempDir.'/.budget', time() - 31);
    LensStore::cleanupDue();
    expect(file_exists($file))->toBeFalse();
});
