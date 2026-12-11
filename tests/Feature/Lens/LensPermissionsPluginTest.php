<?php

use Illuminate\Auth\Access\Events\GateEvaluated;
use Illuminate\Auth\Access\Response as GateResponse;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Auth\User;
use Illuminate\Support\Facades\{Auth, DB};
use LaraDumps\LaraDumps\Lens\{Lens, LensPluginCatalog, LensPlugins};
use LaraDumps\LaraDumps\Lens\Plugins\PermissionsPlugin;

afterEach(function () {
    Lens::end();
    Lens::resetAdapters();
});

function lensScreenBody(array $record, string $id): ?array
{
    foreach ($record['payloads'] as $payload) {
        if (($payload['type'] ?? null) === 'lens_screen' && $payload['body']['id'] === $id) {
            return $payload['body'];
        }
    }

    return null;
}

function bootLensPlugin(string $id): void
{
    $plugin = LensPlugins::get($id);
    expect($plugin)->not->toBeNull();
    LensPlugins::bootSingle($id, $plugin);
}

it('registers Permissions as an official plugin that is off without its key', function () {
    $states = collect(LensPluginCatalog::state())->keyBy('id');

    expect(Lens::plugins()['permissions'])->toBeInstanceOf(PermissionsPlugin::class)
        ->and($states['permissions']['official'])->toBeTrue()
        ->and($states['permissions']['config_key'])->toBe('lens.observers.permissions');

    withLensYaml('    gate: false', function () {
        bootLensPlugin('permissions');
        Lens::begin('req_perm_off');
        event(new GateEvaluated(null, 'delete-post', false, []));

        expect(lensScreenBody(Lens::end(), 'permissions'))->toBeNull();
    });
});

it('lists denied gate checks with their message and skips allowed ones', function () {
    withLensYaml('    permissions: true', function () {
        bootLensPlugin('permissions');
        Lens::begin('req_perm_denied');
        event(new GateEvaluated(null, 'view-post', true, []));
        event(new GateEvaluated(null, 'delete-post', GateResponse::deny('Only owners can delete.'), [7, 'draft']));
        event(new GateEvaluated(null, 'publish-post', false, []));
        $body = lensScreenBody(Lens::end(), 'permissions');

        $table = $body['blocks'][0];
        expect($body['label'])->toBe('Permissions')
            ->and($table['columns'])->toBe(['Denied ability', 'Arguments', 'Message'])
            ->and($table['rows'])->toHaveCount(2)
            ->and($table['rows'][0]['cells'])->toBe(['delete-post', '7, draft', 'Only owners can delete.'])
            ->and($table['rows'][1]['cells'][0])->toBe('publish-post');
    });
});

it('shows the roles and permissions the request already loaded, without new queries', function () {
    withLensYaml('    permissions: true', function () {
        bootLensPlugin('permissions');
        $role = fn (string $name) => (new class() extends Model {})->forceFill(['name' => $name]);

        $user = (new class() extends User {})->forceFill(['id' => 7]);
        Auth::guard()->setUser($user);

        Lens::begin('req_perm_lazy');
        $lazy = collect(lensScreenBody(Lens::end(), 'permissions')['blocks'][0]['items'])->pluck('value', 'key');
        expect($lazy->keys()->all())->toBe(['User', 'Guard', 'Denied checks']);

        $user->setRelation('roles', collect([$role('admin'), $role('editor')]));
        $user->setRelation('permissions', collect());

        DB::enableQueryLog();
        Lens::begin('req_perm_roles');
        $body = lensScreenBody(Lens::end(), 'permissions');
        $queries = DB::getQueryLog();
        DB::disableQueryLog();

        $items = collect($body['blocks'][0]['items'])->pluck('value', 'key');
        expect($queries)->toBe([])
            ->and($items['User'])->toEndWith(':7')
            ->and($items['Roles'])->toBe('admin, editor')
            ->and($items['Direct permissions'])->toBe('—');
    });
});

it('shows an empty state when the request had no denied check and no signed-in user', function () {
    withLensYaml('    permissions: true', function () {
        bootLensPlugin('permissions');
        Auth::guard()->forgetUser();

        Lens::begin('req_perm_empty');
        $body = lensScreenBody(Lens::end(), 'permissions');

        $items = collect($body['blocks'][0]['items'])->pluck('value', 'key');
        expect($body['label'])->toBe('Permissions')
            ->and($body['blocks'])->toHaveCount(1)
            ->and($items->all())->toBe(['User' => 'guest', 'Guard' => 'web', 'Denied checks' => 0]);
    });
});
