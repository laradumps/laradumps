<?php

use Illuminate\Support\Facades\Config as LaravelConfig;
use LaraDumps\LaraDumps\LaraDumpsServiceProvider;
use LaraDumps\LaraDumps\Lens\{Lens, LensContext, LensInspector, LensLivewireState, LensStore};

beforeEach(function () {
    LaravelConfig::set('app.key', 'base64:J25zZWRlc2VjdXJlMTIzNDU2Nzg5MDEyMzQ1Njc4OTA=');
    $this->withCredentials()->withUnencryptedCookie(Lens::BROWSER_COOKIE, LENS_BROWSER);
    $this->tempDir = sys_get_temp_dir().'/laradumps_lens_lw_'.bin2hex(random_bytes(6));
    @mkdir($this->tempDir, 0700, true);
    LensStore::setStorageDir($this->tempDir);
    (new LaraDumpsServiceProvider(app()))->registerLensRoutes();

    $this->page = bin2hex(random_bytes(16));
    $this->token = Lens::token($this->page, LENS_BROWSER);
    LensStore::append($this->page, ['id' => 'rec_lw', 'kind' => 'livewire', 'method' => 'POST', 'path' => '/livewire/update', 'status' => 200, 'duration_ms' => 12.0, 'started_at' => microtime(true), 'payloads' => [], 'summary' => []]);
    $this->state = ['record' => 'rec_lw', 'component' => 'abc123', 'name' => 'checkout-form', 'state' => ['email' => 'a@b.test', 'password' => 'hunter2', 'card' => ['number' => '4242', 'api_token' => 'tok_live_9']]];
    app()->detectEnvironment(fn () => 'local');
});

afterEach(function () {
    foreach (glob($this->tempDir.'/*') ?: [] as $file) {
        @unlink($file);
    }
    @rmdir($this->tempDir);
    LensStore::setStorageDir(null);
    app()->detectEnvironment(fn () => 'testing');
});

it('stores the Livewire state sent by Copy for AI and lens:context prints it redacted', function () {
    $this->postJson("/_laradumps/lens/pages/{$this->page}/livewire-state?token={$this->token}", $this->state)->assertOk()->assertJson(['saved' => true]);

    $report = LensContext::render(LensInspector::find('rec_lw'));

    expect($report)
        ->toContain("## Livewire checkout-form · item livewire-abc123\n```json")
        ->toContain('"email": "a@b.test"')
        ->toContain('"password": "[redacted]"')
        ->toContain('"api_token": "[redacted]"')
        ->not->toContain('hunter2')
        ->not->toContain('tok_live_9');

    expect(LensContext::render(LensInspector::find('rec_lw'), 'livewire-abc123'))->toStartWith('# Lens context')->toContain('item livewire-abc123');
    $this->artisan('lens:context', ['id' => 'rec_lw'])->expectsOutputToContain('## Livewire checkout-form')->assertSuccessful();
});

it('rejects the state outside local: other host, forwarded request, other environment, wrong token or unknown request', function () {
    $url = "/_laradumps/lens/pages/{$this->page}/livewire-state?token={$this->token}";

    $this->postJson('http://shop.example.com'.$url, $this->state)->assertNotFound();
    $this->postJson("/_laradumps/lens/pages/{$this->page}/livewire-state?token=wrong", $this->state)->assertNotFound();
    $this->postJson($url, ['record' => 'missing'] + $this->state)->assertNotFound();

    app()->detectEnvironment(fn () => 'production');
    $this->postJson($url, $this->state)->assertNotFound();
    expect(LensLivewireState::payloads($this->page, 'rec_lw'))->toBe([]);

    app()->detectEnvironment(fn () => 'local');
    $this->withHeader('X-Forwarded-For', '203.0.113.9')->postJson($url, $this->state)->assertNotFound();
    expect(LensLivewireState::payloads($this->page, 'rec_lw'))->toBe([]);
});

it('refuses a state over the size cap', function () {
    $this->postJson("/_laradumps/lens/pages/{$this->page}/livewire-state?token={$this->token}", $this->state)->assertOk();

    $this->postJson("/_laradumps/lens/pages/{$this->page}/livewire-state?token={$this->token}", ['state' => ['blob' => str_repeat('x', LensLivewireState::MAX_BYTES)]] + $this->state)->assertStatus(413);

    expect(LensLivewireState::payloads($this->page, 'rec_lw'))->toHaveCount(1)
        ->and(LensLivewireState::payloads($this->page, 'rec_lw')[0]['body']['state'])->toBe($this->state['state']);
});
