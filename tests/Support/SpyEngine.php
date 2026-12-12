<?php

namespace Tests\Support;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\LazyCollection;
use Laravel\Scout\Builder;
use Laravel\Scout\Engines\Engine;

/** In-memory index double: records which model keys are currently "in the index". */
class SpyEngine extends Engine
{
    /** @var array<int|string, true> */
    public static array $indexed = [];

    /** @var list<string> */
    public static array $calls = [];

    public static function reset(): void
    {
        self::$indexed = [];
        self::$calls = [];
    }

    public function update($models)
    {
        foreach ($models as $m) {
            self::$indexed[$m->getScoutKey()] = true;
            self::$calls[] = 'update:'.$m->getScoutKey();
        }
    }

    public function delete($models)
    {
        foreach ($models as $m) {
            unset(self::$indexed[$m->getScoutKey()]);
            self::$calls[] = 'delete:'.$m->getScoutKey();
        }
    }

    public function search(Builder $builder)
    {
        return [];
    }

    public function paginate(Builder $builder, $perPage, $page)
    {
        return [];
    }

    public function mapIds($results)
    {
        return collect();
    }

    public function map(Builder $builder, $results, $model)
    {
        return new Collection;
    }

    public function lazyMap(Builder $builder, $results, $model)
    {
        return LazyCollection::empty();
    }

    public function getTotalCount($results)
    {
        return 0;
    }

    public function flush($model)
    {
        self::$indexed = [];
    }

    public function createIndex($name, array $options = []) {}

    public function deleteIndex($name) {}
}
