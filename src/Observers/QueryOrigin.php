<?php

declare(strict_types=1);

namespace LaraDumps\LaraDumps\Observers;

use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Database\Query\Builder as QueryBuilder;

final class QueryOrigin
{
    /** @param  array<int, array<string, mixed>>  $frames */
    public static function eloquent(array $frames): bool
    {
        $insideQueryBuilder = false;

        foreach ($frames as $frame) {
            $class = $frame['class'] ?? null;
            if (is_string($class) && is_a($class, QueryBuilder::class, true)) {
                $insideQueryBuilder = true;

                continue;
            }
            if ($insideQueryBuilder) {
                return is_string($class) && (is_a($class, EloquentBuilder::class, true) || is_a($class, Relation::class, true));
            }
        }

        return false;
    }
}
