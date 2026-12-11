<?php

namespace App\Domain\Catalog\Concerns;

use App\Domain\Catalog\Services\SlugGenerator;

/**
 * Fills an empty `slug` from `name` on create. Explicit slugs are left alone
 * (and still protected by the DB unique index).
 */
trait HasUniqueSlug
{
    public static function bootHasUniqueSlug(): void
    {
        static::creating(function ($model) {
            if (blank($model->slug)) {
                $model->slug = app(SlugGenerator::class)->forModel($model::class, (string) $model->name);
            }
        });
    }
}
