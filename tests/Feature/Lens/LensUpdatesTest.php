<?php

use Illuminate\Support\Facades\Config as LaravelConfig;
use LaraDumps\LaraDumps\LaraDumpsServiceProvider;
use LaraDumps\LaraDumps\Lens\{Lens, LensPackagist, LensStore, LensUpdateRunner, LensUpdates};
use Symfony\Component\Process\ExecutableFinder;

beforeEach(function () {
    LaravelConfig::set('app.key', 'base64:J25zZWRlc2VjdXJlMTIzNDU2Nzg5MDEyMzQ1Njc4OTA=');
    $this->tempDir = sys_get_temp_dir().'/laradumps_lens_updates_'.bin2hex(random_bytes(6));
    @mkdir($this->tempDir, 0700, true);
    LensStore::setStorageDir($this->tempDir);
    $this->install = fn (array $packages) => LensUpdates::installedUsing($packages);

    $this->fetched = [];
    $this->serve = function (array $byFile): void {
        LensPackagist::fetchUsing(function (string $url) use ($byFile) {
            $this->fetched[] = $url;
            foreach ($byFile as $file => $versions) {
                if (str_ends_with($url, $file)) {
                    return json_encode(['packages' => [explode('.json', explode('~', $file)[0])[0] => $versions]]);
                }
            }

        });
    };
});

afterEach(function () {
    LensPackagist::fetchUsing(null);
    LensUpdateRunner::runUsing(null);
    LensUpdates::installedUsing(null);
    foreach (scandir($this->tempDir) ?: [] as $file) {
        if ($file !== '.' && $file !== '..') {
            @unlink($this->tempDir.'/'.$file);
        }
    }
    @rmdir($this->tempDir);
    LensStore::setStorageDir(null);
});

it('flags a dev branch whose commit moved on Packagist and asks Packagist once per window', function () {
    ($this->install)(['laradumps/laradumps' => ['6.x-dev', 'aaa111'], 'laradumps/laradumps-core' => ['5.x-dev', 'ccc333']]);
    ($this->serve)([
        'laradumps/laradumps~dev.json' => [['version' => '6.x-dev', 'source' => ['reference' => 'bbb222']], ['version' => '5.x-dev', 'source' => ['reference' => 'old']]],
        'laradumps/laradumps-core~dev.json' => [['version' => '5.x-dev', 'source' => ['reference' => 'ccc333']]],
    ]);

    $report = LensUpdates::check();
    $again = LensUpdates::check();

    expect($report['available'])->toBeTrue()
        ->and($report['command'])->toBe('composer update laradumps/laradumps laradumps/laradumps-core -W')
        ->and($report['packages'][0])->toMatchArray(['installed_ref' => 'aaa111', 'latest_ref' => 'bbb222', 'behind' => true])
        ->and($report['packages'][1]['behind'])->toBeFalse()
        ->and($again['available'])->toBeTrue()
        ->and($this->fetched)->toHaveCount(2);
});

it('compares tags, offering a beta only to a beta install and never a downgrade', function (string $installed, array $published, ?string $latest, bool $behind) {
    ($this->install)(['laradumps/laradumps' => [$installed, 'x']]);
    ($this->serve)(['laradumps/laradumps.json' => array_map(fn (string $v) => ['version' => $v, 'source' => ['reference' => $v]], $published)]);

    $package = LensUpdates::check()['packages'][0];

    expect($package['latest'])->toBe($latest)
        ->and($package['behind'])->toBe($behind);
})->with([
    'stable behind' => ['v5.0.0', ['v5.0.0', 'v5.1.0', 'v5.2.0-beta.1'], 'v5.1.0', true],
    'beta behind' => ['v5.2.0-beta.1', ['v5.1.0', 'v5.2.0-beta.2'], 'v5.2.0-beta.2', true],
    'up to date' => ['v5.1.0', ['v5.0.0', 'v5.1.0'], 'v5.1.0', false],
]);

it('stays quiet when Packagist cannot be reached', function () {
    ($this->install)(['laradumps/laradumps' => ['6.x-dev', 'aaa111']]);
    ($this->serve)([]);

    expect(LensUpdates::check()['available'])->toBeFalse();
});

it('runs composer in the background once and reports how it ended', function () {
    app()->detectEnvironment(fn () => 'local');
    $scripts = [];
    LensUpdateRunner::runUsing(function (string $script) use (&$scripts) {
        $scripts[] = $script;
    });

    $first = LensUpdateRunner::run();
    $second = LensUpdateRunner::run();
    $running = LensUpdateRunner::status()['state'];
    file_put_contents($this->tempDir.'/update.log', "Updating laradumps/laradumps\n");
    file_put_contents($this->tempDir.'/update.exit', "0\n");
    $done = LensUpdateRunner::status();

    expect($first)->toBe(['started' => true])
        ->and($second)->toMatchArray(['started' => false])
        ->and($scripts)->toHaveCount(1)
        ->and($scripts[0])->toContain("update 'laradumps/laradumps' 'laradumps/laradumps-core' -W --no-interaction")
        ->and($running)->toBe('running')
        ->and($done)->toBe(['state' => 'done', 'log' => 'Updating laradumps/laradumps']);
})->skip(fn () => (new ExecutableFinder())->find('composer') === null && ! is_file(base_path('composer.phar')), 'composer not on PATH');

it('keeps the Packagist answer after an update that ended well', function () {
    ($this->install)(['laradumps/laradumps' => ['6.x-dev', 'aaa111']]);
    ($this->serve)(['laradumps/laradumps~dev.json' => [['version' => '6.x-dev', 'source' => ['reference' => 'aaa111']]]]);
    file_put_contents($this->tempDir.'/update.json', json_encode(['started_at' => time()]));
    file_put_contents($this->tempDir.'/update.exit', "0\n");

    foreach (range(1, 3) as $load) {
        LensUpdates::check();
        LensUpdateRunner::status();
    }

    expect($this->fetched)->toHaveCount(1);
});

it('gives composer a home when the web server runs without HOME', function () {
    app()->detectEnvironment(fn () => 'local');
    $scripts = [];
    LensUpdateRunner::runUsing(function (string $script) use (&$scripts) {
        $scripts[] = $script;
    });
    $home = getenv('HOME');
    putenv('HOME');

    try {
        LensUpdateRunner::run();
    } finally {
        putenv('HOME='.$home);
    }

    expect($scripts[0])->toMatch('/&& (HOME|COMPOSER_HOME)=\'[^\']+\' /');
})->skip(fn () => getenv('COMPOSER_HOME') !== false || ((new ExecutableFinder())->find('composer') === null && ! is_file(base_path('composer.phar'))), 'composer not on PATH or COMPOSER_HOME set');

it('refuses to run composer outside the local environment', function () {
    app()->detectEnvironment(fn () => 'production');
    LensUpdateRunner::runUsing(fn () => throw new RuntimeException('must not run'));

    expect(LensUpdateRunner::run())->toMatchArray(['started' => false]);
});

it('serves the report and the update only with the page token', function () {
    $this->withCredentials()->withUnencryptedCookie(Lens::BROWSER_COOKIE, LENS_BROWSER);
    (new LaraDumpsServiceProvider(app()))->registerLensRoutes();
    ($this->install)(['laradumps/laradumps' => ['6.x-dev', 'aaa111']]);
    ($this->serve)(['laradumps/laradumps~dev.json' => [['version' => '6.x-dev', 'source' => ['reference' => 'bbb222']]]]);
    $page = str_repeat('d', 32);
    $token = Lens::token($page, LENS_BROWSER);

    $this->getJson("/_laradumps/lens/pages/{$page}/updates?token={$token}")->assertOk()->assertJsonPath('available', true);
    $this->getJson("/_laradumps/lens/pages/{$page}/updates?token=wrong")->assertNotFound();
    $this->postJson("/_laradumps/lens/pages/{$page}/updates?token=wrong")->assertNotFound();
});
