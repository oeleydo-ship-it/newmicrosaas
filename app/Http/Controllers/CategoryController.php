<?php

namespace App\Http\Controllers;

use App\Domain\Catalog\Models\Category;
use App\Domain\Catalog\Queries\ProductDirectoryQuery;
use App\Domain\Catalog\Services\HomeFeed;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class CategoryController extends Controller
{
    public function index(): Response
    {
        $published = fn (Builder $q) => $q->where('products.status', 'published');

        return Inertia::render('Categories/Index', [
            'categories' => Category::query()
                ->withCount(['products' => $published])
                ->orderBy('sort_order')->orderBy('name')
                ->get()
                ->map(fn (Category $c) => [
                    'id' => $c->id,
                    'name' => $c->name,
                    'slug' => $c->slug,
                    'description' => $c->description,
                    'icon' => $c->icon,
                    'products_count' => (int) $c->products_count,
                ])->all(),
            'seo' => ['canonical' => url('/categories'), 'noindex' => false],
        ]);
    }

    public function show(Request $request, string $slug): Response
    {
        $category = Category::query()->where('slug', $slug)->firstOrFail();

        $filters = ProductDirectoryQuery::normalizeFilters($request->query());
        $filters['category'] = $category->slug; // fixed: the query string cannot override it
        $sort = ProductDirectoryQuery::normalizeSort($request->query('sort'));

        $props = ProductController::listingProps($request, $filters, $sort, url('/categories/'.$category->slug));
        // The fixed category itself does not make the page "filtered".
        $props['seo']['noindex'] = array_diff_key($filters, ['category' => 1]) !== [] || $sort !== 'recent' || $props['products']->currentPage() > 1;

        return Inertia::render('Categories/Show', $props + [
            'category' => $category->only(['name', 'slug', 'description', 'icon']),
        ]);
    }
}
