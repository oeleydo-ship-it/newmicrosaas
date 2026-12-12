<?php

namespace App\Domain\Catalog\Actions;

use App\Domain\Admin\Models\AuditLog;
use App\Domain\Catalog\Enums\ProductStatus;
use App\Domain\Catalog\Models\Product;
use App\Domain\Catalog\Models\ProductFeature;
use App\Domain\Catalog\Models\ProductImage;
use App\Domain\Catalog\Models\ProductLink;
use App\Domain\Catalog\Models\Redirect;
use App\Domain\Catalog\Services\HomeFeed;
use App\Models\User;
use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Merge a duplicate ($drop) into the product to keep ($keep), in ONE transaction with both rows locked:
 * moves tags/categories (union), features/images/links (de-duplicated), fills keep's EMPTY fields from drop,
 * records a redirect /products/{drop} -> /products/{keep}, soft-deletes drop (its slug stays reserved, and Scout
 * removes it from the index), and writes audit rows.
 *
 * Later tasks that add product-owned data (votes, reviews, bookmarks, ...) register their mover here:
 *   MergeProducts::register('votes', fn (Product $keep, Product $drop) => ...);
 */
class MergeProducts
{
    /** @var array<string, Closure(Product, Product): void> */
    private static array $registered = [];

    /** @param Closure(Product, Product): void $mover Runs inside the merge transaction; throw to abort. */
    public static function register(string $name, Closure $mover): void
    {
        self::$registered[$name] = $mover;
    }

    public static function flushRegistered(): void
    {
        self::$registered = [];
    }

    /** @return array<string, Closure(Product, Product): void> name => mover(keep, drop) */
    public static function relations(): array
    {
        return [
            'tags' => fn (Product $k, Product $d) => $k->syncTags($k->tags()->pluck('tags.id')->merge($d->tags()->pluck('tags.id'))->unique()->values()->all()),
            'categories' => fn (Product $k, Product $d) => $k->syncCategories($k->categories()->pluck('categories.id')->merge($d->categories()->pluck('categories.id'))->unique()->values()->all()),
            'features' => fn (Product $k, Product $d) => self::moveUnique($k, $d, ProductFeature::class, 'title', fn (string $v) => mb_strtolower(trim($v)), true),
            'images' => fn (Product $k, Product $d) => self::moveUnique($k, $d, ProductImage::class, 'path', fn (string $v) => $v, true),
            'links' => fn (Product $k, Product $d) => self::moveUnique($k, $d, ProductLink::class, 'url', fn (string $v) => rtrim(mb_strtolower(trim($v)), '/'), false),
        ] + self::$registered;
    }

    public function handle(User $actor, Product $keep, Product $drop): Product
    {
        if ($keep->is($drop)) {
            throw ValidationException::withMessages(['keep_slug' => 'A product cannot be merged into itself.']);
        }

        return DB::transaction(function () use ($actor, $keep, $drop) {
            $rows = Product::withTrashed()->whereIn('id', [$keep->id, $drop->id])->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            $k = $rows->get($keep->id);
            $d = $rows->get($drop->id);

            if (! $k || ! $d || $k->trashed() || $d->trashed()) {
                throw ValidationException::withMessages(['keep_slug' => 'Deleted products cannot be merged.']);
            }

            // A live (published) product must not be redirected to something the public cannot see.
            if ($d->status === ProductStatus::Published && $k->status !== ProductStatus::Published) {
                throw ValidationException::withMessages(['keep_slug' => sprintf('"%s" is %s, so the published duplicate cannot be merged into it. Publish it first.', $k->name, $k->status->value)]);
            }

            foreach (self::relations() as $mover) {
                $mover($k, $d);
            }

            foreach (['tagline', 'description', 'website_url', 'logo_path'] as $field) {
                if (blank($k->{$field}) && filled($d->{$field})) {
                    $k->{$field} = $d->{$field};
                }
            }
            $k->save();

            $fromPath = '/products/'.$d->slug;
            Redirect::point($fromPath, '/products/'.$k->slug);

            $d->delete(); // soft delete: slug stays reserved; Scout drops it from the index

            AuditLog::record($actor, 'product.merged', $k, ['dropped_id' => $d->id, 'dropped_slug' => $d->slug, 'redirect' => $fromPath]);
            AuditLog::record($actor, 'product.merged_away', $d, ['kept_id' => $k->id, 'kept_slug' => $k->slug]);

            DB::afterCommit(fn () => HomeFeed::forget());
            $k->unsetRelations();

            return $k;
        });
    }

    /**
     * Move child rows of $drop to $keep unless $keep already has one with the same normalised $column value.
     * Duplicates stay on the (soft-deleted) drop product.
     *
     * @param  class-string<Model>  $model
     */
    private static function moveUnique(Product $keep, Product $drop, string $model, string $column, Closure $normalise, bool $ordered): void
    {
        $seen = $model::query()->where('product_id', $keep->id)->pluck($column)->map($normalise)->flip()->all();
        $next = $ordered ? ((int) $model::query()->where('product_id', $keep->id)->max('sort_order')) + 1 : 0;

        foreach ($model::query()->where('product_id', $drop->id)->orderBy('id')->get() as $row) {
            $key = $normalise((string) $row->{$column});
            if (isset($seen[$key])) {
                continue;
            }
            $seen[$key] = true;
            $row->product_id = $keep->id;
            if ($ordered) {
                $row->sort_order = $next++;
            }
            $row->save(); // model save (not mass update) so feature observers reindex
        }
    }
}
