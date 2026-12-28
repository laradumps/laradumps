<?php

use Illuminate\Support\Facades\DB;
use LaraDumps\LaraDumps\Lens\LensStore;
use LaraDumps\LaraDumps\Tests\TestCase;

uses(TestCase::class);

beforeEach(function () {
    LensStore::setStorageDir($_SERVER['LENS_TESTS_DIR']);
    DB::select('select 0');
});

describe('an exception', function () {
    beforeEach(fn () => throw new RuntimeException('broken setup'));

    it('breaks in the setup', fn () => expect(true)->toBeTrue());
});

describe('an assertion', function () {
    beforeEach(fn () => expect('setup')->toBe('fine'));

    it('asserts in the setup', fn () => expect(true)->toBeTrue());
});

describe('a teardown after a broken setup', function () {
    beforeEach(fn () => throw new RuntimeException('first failure'));
    afterEach(fn () => expect('teardown')->toBe('fine'));

    it('breaks twice', fn () => expect(true)->toBeTrue());
});

describe('a skip', function () {
    beforeEach(fn () => $this->markTestSkipped('not today'));

    it('skips in the setup', fn () => expect(true)->toBeTrue());
});

describe('a teardown', function () {
    afterEach(fn () => throw new RuntimeException('broken teardown'));

    it('breaks in the teardown', fn () => expect(true)->toBeTrue());
});

it('skips in the body', fn () => $this->markTestSkipped('not today'));

it('passes', fn () => expect(true)->toBeTrue());

it('fails after two queries', function () {
    DB::select('select 1');
    DB::select('select 2');

    expect('body')->toBe('fine');
});
