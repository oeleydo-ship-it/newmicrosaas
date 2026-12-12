<?php

namespace App\Http\Controllers\Admin;

use App\Domain\Catalog\Actions\ManageTag;
use App\Domain\Catalog\Models\Tag;
use App\Http\Requests\Admin\TagRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class TagController extends AdminController
{
    public function index(Request $request): Response
    {
        $this->authorize('viewAny', Tag::class);
        $q = trim((string) $request->query('q', ''));

        $tags = Tag::query()
            ->withCount('products')
            ->when($q !== '', fn ($query) => $query->where('name', 'ilike', '%'.addcslashes(mb_substr($q, 0, 100), '%_\\').'%'))
            ->orderBy('name')->orderBy('id')
            ->paginate(50)->withQueryString()
            ->through(fn (Tag $t) => ['id' => $t->id, 'name' => $t->name, 'slug' => $t->slug, 'products_count' => $t->products_count]);

        return Inertia::render('Admin/Tags/Index', ['tags' => $tags, 'filters' => ['q' => $q]]);
    }

    public function store(TagRequest $request, ManageTag $manage): RedirectResponse
    {
        $this->authorize('create', Tag::class);
        $manage->create($request->user(), $request->validated());

        return $this->toast(back(), 'Tag created.');
    }

    public function update(TagRequest $request, Tag $tag, ManageTag $manage): RedirectResponse
    {
        $this->authorize('update', $tag);
        $manage->rename($request->user(), $tag, $request->validated('name'));

        return $this->toast(back(), 'Tag renamed.');
    }

    public function destroy(Request $request, Tag $tag, ManageTag $manage): RedirectResponse
    {
        $this->authorize('delete', $tag);
        $manage->delete($request->user(), $tag);

        return $this->toast(back(), 'Tag deleted.');
    }
}
