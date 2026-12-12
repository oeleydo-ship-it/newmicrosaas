<?php

namespace App\Domain\Catalog\Actions;

use App\Domain\Admin\Models\AuditLog;
use App\Domain\Catalog\Models\Tag;
use App\Domain\Catalog\Services\SlugRetry;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class ManageTag
{
    /** @param array{name: string} $data */
    public function create(User $actor, array $data): Tag
    {
        return SlugRetry::run(fn () => DB::transaction(function () use ($actor, $data) {
            $tag = Tag::create(['name' => $data['name'], 'slug' => null]);
            AuditLog::record($actor, 'tag.created', $tag, ['name' => $tag->name, 'slug' => $tag->slug]);

            return $tag;
        }));
    }

    /** Renames only; the slug is kept so existing URLs stay valid. The observer re-indexes the tag's products. */
    public function rename(User $actor, Tag $tag, string $name): Tag
    {
        return DB::transaction(function () use ($actor, $tag, $name) {
            $before = $tag->name;
            $tag->name = $name;
            $tag->save();
            AuditLog::record($actor, 'tag.updated', $tag, ['before' => $before, 'after' => $name]);

            return $tag;
        });
    }

    public function delete(User $actor, Tag $tag): void
    {
        DB::transaction(function () use ($actor, $tag) {
            $count = DB::table('product_tags')->where('tag_id', $tag->id)->count();
            AuditLog::record($actor, 'tag.deleted', $tag, ['name' => $tag->name, 'slug' => $tag->slug, 'products_detached' => $count]);
            $tag->delete(); // pivots cascade; ReindexProducts observer re-indexes affected products
        });
    }
}
