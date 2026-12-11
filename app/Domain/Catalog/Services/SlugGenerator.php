<?php

namespace App\Domain\Catalog\Services;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

/**
 * Builds URL slugs: Str::slug, then "-2", "-3", ... on collision.
 *
 * The DB unique index remains the source of truth; this only avoids needless
 * collisions. Soft-deleted rows keep their slug reserved (see forModel()).
 */
class SlugGenerator
{
    private const BASE_MAX = 200;

    /**
     * @param  callable(string): bool  $exists
     */
    public function generate(string $name, callable $exists): string
    {
        $base = Str::limit(Str::slug($name), self::BASE_MAX, '');
        $base = trim($base, '-') ?: 'item';

        $candidate = $base;
        for ($i = 2; $exists($candidate); $i++) {
            $candidate = $base.'-'.$i;
        }

        return $candidate;
    }

    /**
     * @param  class-string<Model>  $modelClass
     */
    public function forModel(string $modelClass, string $name, ?int $ignoreId = null): string
    {
        return $this->generate($name, function (string $slug) use ($modelClass, $ignoreId) {
            $query = $modelClass::query();
            if (in_array(SoftDeletes::class, class_uses_recursive($modelClass), true)) {
                $query->withTrashed();
            }
            if ($ignoreId !== null) {
                $query->whereKeyNot($ignoreId);
            }

            return $query->where('slug', $slug)->exists();
        });
    }
}
