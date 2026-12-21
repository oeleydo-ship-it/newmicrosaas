<?php

namespace App\Domain\Content\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

#[Fillable(['name', 'slug', 'description'])]
class BlogCategory extends Model
{
    public function posts(): HasMany
    {
        return $this->hasMany(BlogPost::class);
    }

    public static function named(string $name): self
    {
        $name = trim(Str::limit(trim($name), 80, ''));

        return static::query()->whereRaw('lower(name) = ?', [mb_strtolower($name)])->first()
            ?? static::query()->firstOrCreate(['slug' => Str::slug($name) ?: substr(md5($name), 0, 10)], ['name' => $name]);
    }
}
