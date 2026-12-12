<?php

namespace App\Http\Controllers\Admin;

use App\Domain\Catalog\Actions\ManageCategory;
use App\Domain\Catalog\CategoryIcons;
use App\Domain\Catalog\Models\Category;
use App\Http\Requests\Admin\CategoryRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class CategoryController extends AdminController
{
    public function index(): Response
    {
        $this->authorize('viewAny', Category::class);

        $counts = DB::table('product_categories')->select('category_id', DB::raw('count(*) as n'))->groupBy('category_id')->pluck('n', 'category_id');
        $all = Category::query()->orderBy('sort_order')->orderBy('name')->orderBy('id')->get();
        $byParent = $all->groupBy(fn (Category $c) => $c->parent_id ?? 0);

        $rows = [];
        $walk = function (int $parent, int $depth) use (&$walk, &$rows, $byParent, $counts) {
            foreach ($byParent->get($parent, []) as $c) {
                $rows[] = [
                    'id' => $c->id,
                    'parent_id' => $c->parent_id,
                    'name' => $c->name,
                    'slug' => $c->slug,
                    'description' => $c->description,
                    'icon' => $c->icon,
                    'sort_order' => $c->sort_order,
                    'seo_title' => $c->seo_title,
                    'seo_description' => $c->seo_description,
                    'depth' => $depth,
                    'products_count' => (int) ($counts[$c->id] ?? 0),
                    'children_count' => $byParent->get($c->id, collect())->count(),
                ];
                $walk($c->id, $depth + 1);
            }
        };
        $walk(0, 0);

        return Inertia::render('Admin/Categories/Index', ['categories' => $rows, 'icons' => CategoryIcons::ALL]);
    }

    public function store(CategoryRequest $request, ManageCategory $manage): RedirectResponse
    {
        $this->authorize('create', Category::class);
        $manage->create($request->user(), $request->validated());

        return $this->toast(back(), 'Category created.');
    }

    public function update(CategoryRequest $request, Category $category, ManageCategory $manage): RedirectResponse
    {
        $this->authorize('update', $category);
        $manage->update($request->user(), $category, $request->validated());

        return $this->toast(back(), 'Category saved.');
    }

    public function destroy(Request $request, Category $category, ManageCategory $manage): RedirectResponse
    {
        $this->authorize('delete', $category);
        $data = $request->validate(['reassign_to' => ['nullable', 'integer']]);
        $manage->delete($request->user(), $category, isset($data['reassign_to']) ? (int) $data['reassign_to'] : null);

        return $this->toast(back(), 'Category deleted.');
    }

    public function move(Request $request, Category $category, ManageCategory $manage): RedirectResponse
    {
        $this->authorize('update', $category);
        $data = $request->validate(['direction' => ['required', Rule::in(['up', 'down'])]]);
        $manage->move($request->user(), $category, $data['direction']);

        return back();
    }
}
