<?php

use LaraDumps\LaraDumps\Lens\{LensFile, LensLivewireState, LensStore, LensTabs};

beforeEach(function (): void {
    $this->dir = sys_get_temp_dir().'/lens-file-'.bin2hex(random_bytes(6));
    mkdir($this->dir);
    LensStore::setStorageDir($this->dir);
});

afterEach(function (): void {
    LensStore::setStorageDir(null);
    array_map(unlink(...), glob($this->dir.'/*') ?: []);
    rmdir($this->dir);
});

function writerInTheMiddleOf(string $file, string $content): mixed
{
    $code = '$h = fopen($argv[1], "c+"); flock($h, LOCK_EX); ftruncate($h, 0); echo "locked\n"; usleep(150000); fwrite($h, $argv[2]);';
    $process = proc_open([PHP_BINARY, '-r', $code, '--', $file, $content], [1 => ['pipe', 'w']], $pipes);
    expect(fgets($pipes[1]))->toBe("locked\n");

    return $process;
}

it('waits for a write in progress instead of reading an empty file', function (): void {
    $browser = str_repeat('a', 32);
    $page = str_repeat('b', 32);
    LensTabs::rememberPage($browser, $page, '/orders');
    $file = $this->dir.'/browser-'.$browser.'.json';

    $writer = writerInTheMiddleOf($file, (string) file_get_contents($file));

    expect(LensTabs::pageFor($browser, '/orders'))->toBe($page);
    proc_close($writer);
});

it('keeps both components when two requests save their Livewire state together', function (): void {
    $page = str_repeat('c', 32);
    $writer = writerInTheMiddleOf($this->dir.'/livewire-'.$page.'.json', '{"req":{"first":{"name":"First","state":{}}}}');

    expect(LensLivewireState::save($page, 'req', 'second', 'Second', ['n' => 1]))->toBeTrue()
        ->and(array_column(LensLivewireState::payloads($page, 'req'), 'id'))->toBe(['livewire-first', 'livewire-second']);
    proc_close($writer);
});

it('leaves the file alone when the change returns null', function (): void {
    $file = $this->dir.'/data.json';
    file_put_contents($file, '{"a":1}');

    LensFile::updateJson($file, static fn (): ?array => null);

    expect(LensFile::readJson($file))->toBe(['a' => 1])
        ->and(LensFile::readJson($this->dir.'/missing.json'))->toBe([]);
});
