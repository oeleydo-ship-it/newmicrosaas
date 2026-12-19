<?php

namespace App\Domain\Catalog\Actions;

use App\Domain\Admin\Models\AuditLog;
use App\Domain\Catalog\Models\Category;
use App\Domain\Catalog\Models\Product;
use App\Domain\Catalog\Models\Redirect;
use App\Domain\Catalog\Services\SlugRetry;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ManageCategory
{
    private const FIELDS = ['parent_id', 'name', 'description', 'icon', 'sort_order', 'seo_title', 'seo_description'];

    /** @param array<string, mixed> $data */
    public function create(User $actor, array $data): Category
    {
        $explicit = filled($data['slug'] ?? null);

        return SlugRetry::run(fn () => DB::transaction(function () use ($actor, $data, $explicit) {
            $attrs = array_intersect_key($data, array_flip(self::FIELDS));
            $attrs['sort_order'] = (int) ($attrs['sort_order'] ?? 0); // column is NOT NULL
            $category = Category::create($attrs + ['slug' => $explicit ? $data['slug'] : null]);
            AuditLog::record($actor, 'category.created', $category, ['name' => $category->name, 'slug' => $category->slug]);

            return $category;
        }), regenerates: ! $explicit);
    }

    /** @param array<string, mixed> $data */
    public function update(User $actor, Category $category, array $data): Category
    {
        $this->assertNoCycle($category, isset($data['parent_id']) ? (int) $data['parent_id'] : null);

        return SlugRetry::run(fn () => DB::transaction(function () use ($actor, $category, $data) {
            $attrs = array_intersect_key($data, array_flip(self::FIELDS));
            if (array_key_exists('sort_order', $attrs)) {
                $attrs['sort_order'] = (int) ($attrs['sort_order'] ?? 0); // column is NOT NULL
            }
            $category->fill($attrs);
            if (filled($data['slug'] ?? null)) {
                $category->slug = $data['slug'];
            }
            $changed = array_keys($category->getDirty());
            $oldSlug = $category->getOriginal('slug');
            $category->save();
            // Keep old links and search results working: 301 from the previous URL.
            if (in_array('slug', $changed, true) && filled($oldSlug)) {
                Redirect::point('/categories/'.$oldSlug, '/categories/'.$category->slug);
            }
            AuditLog::record($actor, 'category.updated', $category, ['changed' => $changed]);

            return $category;
        }), regenerates: false);
    }

    /** The parent may not be the category itself or any of its descendants. */
    public function assertNoCycle(Category $category, ?int $parentId): void
    {
        $seen = [];
        for ($id = $parentId; $id !== null && ! isset($seen[$id]); $id = Category::query()->whereKey($id)->value('parent_id')) {
            if ($id === $category->id) {
                throw ValidationException::withMessages(['parent_id' => 'A category cannot be its own parent or sit under one of its own subcategories.']);
            }
            $seen[$id] = true;
        }
    }

    /**
     * Refuses while the category has subcategories, or has products and no reassign target is given.
     * With a target, the products are moved to it first (through the reindexing wrappers).
     */
    public function delete(User $actor, Category $category, ?int $reassignTo = null): void
    {
        DB::transaction(function () use ($actor, $category, $reassignTo) {
            Category::query()->whereKey($category->id)->lockForUpdate()->firstOrFail();

            if (Category::query()->where('parent_id', $category->id)->exists()) {
                throw ValidationException::withMessages(['category' => 'Move or delete its subcategories first.']);
            }

            $productIds = DB::table('product_categories')->where('category_id', $category->id)->pluck('product_id');

            if ($productIds->isNotEmpty() && $reassignTo === null) {
                throw ValidationException::withMessages(['category' => sprintf('This category has %d product(s). Choose a category to reassign them to, or empty it first.', $productIds->count())]);
            }

            if ($reassignTo !== null) {
                if ($reassignTo === $category->id || ! Category::query()->whereKey($reassignTo)->exists()) {
                    throw ValidationException::withMessages(['reassign_to' => 'Choose a different, existing category to reassign products to.']);
                }
                Product::withTrashed()->whereIn('id', $productIds)->get()->each(fn (Product $p) => $p->attachCategory($reassignTo));
            }

            AuditLog::record($actor, 'category.deleted', $category, ['name' => $category->name, 'slug' => $category->slug, 'reassigned_to' => $reassignTo, 'products_moved' => $productIds->count()]);
            $category->delete();
        });
    }

    /** Swap with the previous/next sibling. Siblings are renumbered 0..n first so equal sort_order values can't make this a no-op. */
    public function move(User $actor, Category $category, string $direction): void
    {
        DB::transaction(function () use ($actor, $category, $direction) {
            $siblings = Category::query()
                ->where('parent_id', $category->parent_id)
                ->orderBy('sort_order')->orderBy('name')->orderBy('id')
                ->lockForUpdate()->get()->values();

            $i = $siblings->search(fn (Category $c) => $c->id === $category->id);
            $j = $direction === 'up' ? $i - 1 : $i + 1;
            if ($i === false || $j < 0 || $j >= $siblings->count()) {
                return;
            }

            $order = $siblings->all();
            [$order[$i], $order[$j]] = [$order[$j], $order[$i]];

            foreach ($order as $position => $c) {
                if ($c->sort_order !== $position) {
                    $c->sort_order = $position;
                    $c->save();
                }
            }

            AuditLog::record($actor, 'category.moved', $category, ['direction' => $direction]);
        });
    }
}
