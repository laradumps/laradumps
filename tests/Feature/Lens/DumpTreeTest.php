<?php

use LaraDumps\LaraDumps\Lens\Lens;
use LaraDumps\LaraDumpsCore\Actions\{DumpTree, WireEncoder};
use Symfony\Component\VarDumper\Cloner\VarCloner;

class DumpTreeParent
{
    private string $secret = 'parent';
}

#[AllowDynamicProperties]
class DumpTreeFixture extends DumpTreeParent
{
    public ?self $self = null;

    protected array $items = [1, 'two' => 2.0];

    private bool $flag = true;
}

afterEach(function () {
    Lens::end();
});

it('keeps every property with its visibility, scalar types and object refs', function () {
    $fixture = new DumpTreeFixture();
    $fixture->self = $fixture;
    $fixture->dynamic = "bin\xff";

    $tree = DumpTree::from((new VarCloner())->cloneVar($fixture))['ld'];
    $keys = array_column($tree['k'], 1, 0);

    expect($tree['t'])->toBe('o')
        ->and($tree['c'])->toBe(DumpTreeFixture::class)
        ->and(array_keys($keys))->toBe(['-secret', '+self', '#items', '-flag', '+dynamic'])
        ->and($keys['+self'])->toMatchArray(['t' => 'o', 'ref' => 1])
        ->and($keys['+self'])->not->toHaveKey('k')
        ->and($keys['#items'])->toBe(['t' => 'a', 'n' => 2, 'k' => [[0, 1], ['two', ['t' => 'f', 'v' => '2.0']]]])
        ->and($keys['-flag'])->toBeTrue()
        ->and($keys['+dynamic'])->toBe(['t' => 's', 'v' => 'binÿ', 'bin' => 1])
        ->and(json_encode($tree))->not->toBeFalse();
});

it('marks items the cloner left out', function () {
    $cloner = new VarCloner();
    $cloner->setMaxItems(2);

    $tree = DumpTree::from($cloner->cloneVar([[1, 2, 3], 'b']))['ld'];

    expect(json_encode($tree))->toContain('"cut"');
});

it('records observer values as trees', function () {
    Lens::begin('req_tree');

    [$html, $id] = WireEncoder::encode(['user' => ['name' => 'Luan']]);
    Lens::record(['type' => 'jobs', 'body' => ['job' => [$html, $id], 'status' => 'Queued', 'note' => '<pre>x']]);

    $payload = Lens::end()['payloads'][0];

    expect($payload['body']['job'][0])->toBe(['ld' => ['t' => 'a', 'n' => 1, 'k' => [['user', ['t' => 'a', 'n' => 1, 'k' => [['name', 'Luan']]]]]]])
        ->and($payload['body']['job'][1])->toBe($id)
        ->and($payload['body']['note'])->toBe('<pre>x');
});
