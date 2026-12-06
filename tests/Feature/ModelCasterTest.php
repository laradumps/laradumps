<?php

use Illuminate\Database\Eloquent\Model;
use LaraDumps\LaraDumpsCore\Actions\WireEncoder;

final class ModelCasterUser extends Model
{
    protected $guarded = [];

    public $timestamps = false;
}

it('dumps a model as its attributes and loaded relations, without Eloquent internals', function () {
    $user = (new ModelCasterUser())->forceFill(['id' => 1, 'name' => 'Ana']);
    $user->setRelation('friends', collect([(new ModelCasterUser())->forceFill(['id' => 2, 'name' => 'Bia'])]));

    $node = WireEncoder::encode($user)[0]['ld'];
    $keys = array_column($node['k'], 0);

    expect($node['c'])->toBe(ModelCasterUser::class)
        ->and($keys)->toBe(['+id', '+name', '~friends'])
        ->and($node['k'][1][1])->toBe('Ana');
});

it('shows the original value of changed attributes', function () {
    $user = (new ModelCasterUser())->forceFill(['id' => 1, 'name' => 'Ana']);
    $user->syncOriginal();
    $user->name = 'Bia';

    $node = WireEncoder::encode($user)[0]['ld'];

    expect(array_column($node['k'], 1, 0))->toMatchArray(['+name' => 'Bia', '~original' => ['t' => 'a', 'n' => 1, 'k' => [['name', 'Ana']]]]);
});
