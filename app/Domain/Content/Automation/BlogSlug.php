<?php

namespace App\Domain\Content\Automation;

use App\Domain\Content\Models\BlogPost;
use App\Support\Seo\ShortSlug;
use Illuminate\Support\Str;

final class BlogSlug
{
    /** A free slug; deleted posts keep theirs. The unique index settles a race, and the job then tries again. */
    public static function unique(string $text, ?int $exceptPost = null): string
    {
        $base = ShortSlug::from($text, 'article-'.Str::lower(Str::random(6)));
        $slug = $base;
        for ($i = 2; BlogPost::withTrashed()->where('slug', $slug)->when($exceptPost, fn ($q) => $q->whereKeyNot($exceptPost))->exists(); $i++) {
            $slug = "{$base}-{$i}";
        }

        return $slug;
    }

    /** @return list<string> */
    public static function tags(mixed $tags): array
    {
        $clean = array_filter(array_map(fn ($t) => is_string($t) ? trim(Str::limit(trim(strip_tags($t), " \t#"), 40, '')) : '', is_array($tags) ? $tags : []));

        return array_slice(array_values(array_intersect_key($clean, array_unique(array_map('mb_strtolower', $clean)))), 0, 8);
    }
}
