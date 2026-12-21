<?php

namespace App\Domain\Content\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Str;

#[Fillable(['name', 'slug'])]
class BlogTag extends Model
{
    public function posts(): BelongsToMany
    {
        return $this->belongsToMany(BlogPost::class, 'blog_post_tags');
    }

    public static function named(string $name): self
    {
        $name = trim(Str::limit(trim($name), 60, ''));

        return static::query()->whereRaw('lower(name) = ?', [mb_strtolower($name)])->first()
            ?? static::query()->firstOrCreate(['slug' => Str::slug($name) ?: substr(md5($name), 0, 10)], ['name' => $name]);
    }
}
