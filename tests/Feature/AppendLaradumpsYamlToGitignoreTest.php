<?php

use LaraDumps\LaraDumps\Actions\AppendLaradumpsYamlToGitignore;

function inTempDir(?string $gitignore, callable $fn): void
{
    $dir = sys_get_temp_dir().'/ld_gitignore_'.uniqid();
    mkdir($dir);
    $cwd = getcwd();
    chdir($dir);

    if ($gitignore !== null) {
        file_put_contents('.gitignore', $gitignore);
    }

    try {
        $fn();
    } finally {
        chdir($cwd);
        @unlink($dir.'/.gitignore');
        @rmdir($dir);
    }
}

it('adds laradumps.yaml when only the backup is ignored', function () {
    inTempDir("/vendor\nlaradumps.yaml.bak", function () {
        expect(AppendLaradumpsYamlToGitignore::handle())->toBeTrue()
            ->and(file_get_contents('.gitignore'))->toBe("/vendor\nlaradumps.yaml.bak\nlaradumps.yaml".PHP_EOL);
    });
});

it('does nothing when laradumps.yaml is already ignored', function (string $line) {
    inTempDir("/vendor\n{$line}\n", function () {
        expect(AppendLaradumpsYamlToGitignore::handle())->toBeFalse();
    });
})->with(['laradumps.yaml', '/laradumps.yaml', '  laradumps.yaml  ']);

it('does nothing without a .gitignore', function () {
    inTempDir(null, function () {
        expect(AppendLaradumpsYamlToGitignore::handle())->toBeFalse()
            ->and(file_exists('.gitignore'))->toBeFalse();
    });
});
