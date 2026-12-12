<?php

namespace Tests\Support;

use Laravel\Scout\Builder;
use Laravel\Scout\Engines\CollectionEngine;

/** Records the where clauses the app sends to the engine; returns no hits. */
class RecordingEngine extends CollectionEngine
{
    /** @var list<array<int, array{field: string, operator: string, value: mixed}>> */
    public static array $wheres = [];

    public function search(Builder $builder)
    {
        self::$wheres[] = $builder->wheres;

        return ['results' => [], 'total' => 0];
    }

    public function paginate(Builder $builder, $perPage, $page)
    {
        return $this->search($builder);
    }
}
