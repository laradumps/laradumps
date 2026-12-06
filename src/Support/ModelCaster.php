<?php

namespace LaraDumps\LaraDumps\Support;

use Illuminate\Database\Eloquent\Model;
use Symfony\Component\VarDumper\Caster\Caster;

final class ModelCaster
{
    /** @return array<string, mixed> */
    public static function cast(Model $model): array
    {
        $result = [];

        foreach ($model->getAttributes() as $key => $value) {
            $result[Caster::PREFIX_DYNAMIC.$key] = $value;
        }

        foreach ($model->getRelations() as $name => $relation) {
            $result[Caster::PREFIX_VIRTUAL.$name] = $relation;
        }

        $changed = array_intersect_key($model->getRawOriginal(), $model->getDirty());

        if ($changed !== []) {
            $result[Caster::PREFIX_VIRTUAL.'original'] = $changed;
        }

        return $result;
    }
}
