<?php

use Illuminate\Support\Facades\DB;
use LaraDumps\LaraDumps\Lens\{Lens, LensStore, LensTests};
use PHPUnit\Event\Code\{TestDox, TestMethod, ThrowableBuilder};
use PHPUnit\Event\TestData\TestDataCollection;
use PHPUnit\Metadata\MetadataCollection;

beforeEach(function () {
    $this->tempDir = sys_get_temp_dir().'/laradumps_lens_tests_'.bin2hex(random_bytes(6));
    @mkdir($this->tempDir, 0700, true);
    LensStore::setStorageDir($this->tempDir);
});

afterEach(function () {
    Lens::end();
    array_map('unlink', glob($this->tempDir.'/*') ?: []);
    @rmdir($this->tempDir);
    LensStore::setStorageDir(null);
});

function lensTestMethod(string $class = 'Tests\\Feature\\OrderTest', string $file = '/app/tests/Feature/OrderTest.php'): TestMethod
{
    return new TestMethod(
        $class,
        'test_it_ships',
        $file,
        10,
        new TestDox('Order', 'It ships', 'It ships'),
        MetadataCollection::fromArray([]),
        TestDataCollection::fromArray([]),
    );
}

it('stores nothing for a test that passes', function () {
    LensTests::start(lensTestMethod());
    DB::select('select 1');
    LensTests::finish();

    expect(LensStore::backend())->toBe([])
        ->and(Lens::recording())->toBeFalse();
});

it('stores a failed test with what it ran', function () {
    LensTests::start(lensTestMethod());
    DB::select('select 1');
    LensTests::outcome(500, ThrowableBuilder::from(new RuntimeException('boom')));
    LensTests::finish();

    $records = LensStore::backend();

    expect($records)->toHaveCount(1)
        ->and($records[0])->toMatchArray(['kind' => 'test', 'method' => 'TEST', 'path' => 'OrderTest › It ships', 'route' => '/app/tests/Feature/OrderTest.php:10', 'status' => 500, 'exception' => 'boom'])
        ->and(array_column($records[0]['payloads'], 'type'))->toContain('queries');
});

it('keeps the last backend records and reads after a cursor', function () {
    foreach (range(1, LensStore::MAX_BACKEND_RECORDS + 5) as $i) {
        LensStore::appendBackend(['id' => "r{$i}", 'kind' => 'command', 'payloads' => []]);
    }

    $records = LensStore::backend();
    $last = LensStore::MAX_BACKEND_RECORDS + 5;

    expect($records)->toHaveCount(LensStore::MAX_BACKEND_RECORDS)
        ->and($records[0]['id'])->toBe('r6')
        ->and(array_column(LensStore::backend('r'.($last - 2)), 'id'))->toBe(['r'.($last - 1), "r{$last}"])
        ->and(LensStore::backend('gone'))->toHaveCount(LensStore::MAX_BACKEND_RECORDS);
});

it('stores a passing test when all tests are kept', function () {
    LensTests::keepPassed();
    LensTests::start(lensTestMethod());
    DB::select('select 1');
    LensTests::finish();
    LensTests::keepPassed(false);

    $records = LensStore::backend();

    expect($records)->toHaveCount(1)
        ->and($records[0])->toMatchArray(['kind' => 'test', 'status' => 200, 'exception' => '']);
});

it('records a span around a callback and returns its value', function () {
    Lens::begin('span-req');
    $value = Lens::span('Import CSV', fn () => 42);
    $stop = Lens::span('Manual');
    $stop();
    $pending = Lens::end();

    $spans = array_values(array_filter($pending['payloads'], fn (array $p) => $p['type'] === 'lens_span'));

    expect($value)->toBe(42)
        ->and(array_column(array_column($spans, 'body'), 'label'))->toBe(['Import CSV', 'Manual'])
        ->and($spans[0]['body']['duration'])->toBeFloat()
        ->and($spans[0]['src']['file'])->toBe(__FILE__)
        ->and(Lens::tabOf('lens_span'))->toBeNull();
});

it('points a failed test at the line that failed', function () {
    LensTests::start(lensTestMethod(file: __FILE__));
    $line = __LINE__ + 1;
    LensTests::outcome(500, ThrowableBuilder::from(new RuntimeException('boom')));
    LensTests::finish();

    expect(LensStore::backend()[0]['route'])->toBe(__FILE__.':'.$line);
});

it('reads the test file of a Pest test', function () {
    LensTests::keepPassed();
    LensTests::start(lensTestMethod(LensPestLikeTest::class, '/app/vendor/pestphp/pest/src/Factories/TestCaseFactory.php(179) : eval()\'d code'));
    LensTests::finish();
    LensTests::keepPassed(false);

    expect(LensStore::backend()[0]['route'])->toBe('/app/tests/Feature/OrderTest.php');
});

final class LensPestLikeTest
{
    public static string $__filename = '/app/tests/Feature/OrderTest.php';
}
