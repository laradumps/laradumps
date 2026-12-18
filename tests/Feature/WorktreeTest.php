<?php

use LaraDumps\LaraDumps\Lens\{Lens, LensGit};
use LaraDumps\LaraDumps\Support\Worktree;
use LaraDumps\LaraDumpsCore\Actions\Config;

beforeEach(function () {
    $this->root = sys_get_temp_dir().'/ld_worktree_'.bin2hex(random_bytes(6));
    mkdir($this->root, 0700, true);
});

afterEach(function () {
    Worktree::reset();
    Lens::resetEnabledCache();
    putenv(Worktree::ENV);
    unset($_ENV[Worktree::ENV], $_SERVER[Worktree::ENV]);

    $items = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($this->root, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
    foreach ($items as $item) {
        $item->isDir() ? rmdir($item->getPathname()) : unlink($item->getPathname());
    }
    rmdir($this->root);
});

function worktreeFixture(string $root): array
{
    $main = $root.'/main';
    $gitDir = $main.'/.git/worktrees/feature';
    mkdir($gitDir, 0700, true);
    mkdir($main.'/.git/refs/heads', 0700, true);
    file_put_contents($main.'/.git/refs/heads/feature', str_repeat('a', 40)."\n");
    file_put_contents($gitDir.'/commondir', "../..\n");
    file_put_contents($gitDir.'/HEAD', "ref: refs/heads/feature\n");

    $tree = $root.'/feature';
    mkdir($tree.'/app/Http', 0700, true);
    file_put_contents($tree.'/.git', "gitdir: {$gitDir}\n");

    return [$main, $tree];
}

it('treats the main checkout as no worktree', function () {
    [$main] = worktreeFixture($this->root);

    expect(Worktree::linked($main))->toBeFalse();
});

it('detects a linked worktree, also from a folder inside it', function () {
    [, $tree] = worktreeFixture($this->root);

    expect(Worktree::linked($tree))->toBeTrue()
        ->and(Worktree::linked($tree.'/app/Http'))->toBeTrue();
});

it('detects a worktree whose gitdir path cannot be read, as inside Docker', function () {
    mkdir($this->root.'/app');
    file_put_contents($this->root.'/app/.git', "gitdir: /Users/someone/code/shop/.git/worktrees/checkout\n");

    expect(Worktree::linked($this->root.'/app'))->toBeTrue();
});

it('does not treat a submodule or a folder without git as a worktree', function () {
    mkdir($this->root.'/super/.git/modules/lib', 0700, true);
    mkdir($this->root.'/super/lib');
    file_put_contents($this->root.'/super/lib/.git', "gitdir: ../.git/modules/lib\n");
    mkdir($this->root.'/plain');

    expect(Worktree::linked($this->root.'/super/lib'))->toBeFalse()
        ->and(Worktree::linked($this->root.'/plain'))->toBeFalse();
});

it('resolves a relative gitdir against the folder of the .git file', function () {
    file_put_contents($this->root.'/.git', "gitdir: ../main/.git/worktrees/x\n");

    expect(Worktree::gitDir($this->root, $this->root.'/.git'))->toBe($this->root.DIRECTORY_SEPARATOR.'../main/.git/worktrees/x')
        ->and(Worktree::gitDir($this->root, $this->root.'/missing'))->toBeNull();
});

it('still reads the branch and commit of a worktree for Lens', function () {
    [, $tree] = worktreeFixture($this->root);

    expect(LensGit::head($tree))->toBe(['branch' => 'feature', 'commit' => str_repeat('a', 40)]);
});

it('turns back on only when LARADUMPS_WORKTREE is true', function () {
    expect(Worktree::allowed())->toBeFalse();

    putenv(Worktree::ENV.'=false');
    expect(Worktree::allowed())->toBeFalse();

    putenv(Worktree::ENV.'=true');
    expect(Worktree::allowed())->toBeTrue();

    putenv(Worktree::ENV);
    $_ENV[Worktree::ENV] = 'true';
    expect(Worktree::allowed())->toBeTrue();
});

it('never turns itself off while the test suite runs', function () {
    expect(Worktree::off())->toBeFalse();
});

it('keeps Lens off for workers in a worktree', function () {
    config(['app.debug' => true]);
    Config::sendInTests(true);

    try {
        Worktree::fake(true);
        expect(Lens::enabledForWorker())->toBeFalse();

        Worktree::fake(false);
        expect(Lens::enabledForWorker())->toBeTrue();
    } finally {
        Config::sendInTests(false);
    }
});

it('makes the lens commands say why they have nothing to read in a worktree', function (string $command) {
    Worktree::fake(true);

    $this->artisan($command)
        ->expectsOutputToContain('LaraDumps is off in this git worktree')
        ->assertExitCode(1);
})->with(['lens:requests', 'lens:queries', 'lens:context', 'lens:compare', 'lens:watch']);
