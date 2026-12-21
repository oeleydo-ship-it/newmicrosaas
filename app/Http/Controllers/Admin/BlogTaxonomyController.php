<?php

namespace App\Http\Controllers\Admin;

use App\Domain\Content\Models\BlogCategory;
use App\Domain\Content\Models\BlogPost;
use App\Domain\Content\Models\BlogTag;
use App\Http\Controllers\Controller;
use App\Domain\Discovery\Jobs\SitemapGenerator;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Blog categories and tags. Renaming one renames it on every article. */
class BlogTaxonomyController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('Admin/Blog/Taxonomy', [
            'categories' => BlogCategory::query()->withCount('posts')->orderBy('name')->get(['id', 'name', 'slug', 'description']),
            'tags' => BlogTag::query()->withCount('posts')->orderBy('name')->get(['id', 'name', 'slug']),
        ]);
    }

    public function store(Request $request, string $type): RedirectResponse
    {
        $this->model($type)->newQuery()->create($this->data($request, $type));

        return back()->with('toast', BlogAutomationController::toast(ucfirst($type).' added.'));
    }

    public function update(Request $request, string $type, int $id): RedirectResponse
    {
        $record = $this->model($type)->newQuery()->findOrFail($id);
        $data = $this->data($request, $type, $record);
        DB::transaction(function () use ($record, $data, $type) {
            $old = $record->name;
            $record->update($data);
            // The articles carry the name as text as well.
            if ($type === 'category') {
                BlogPost::withTrashed()->where('blog_category_id', $record->id)->toBase()->update(['category' => $record->name]);
            } else {
                foreach ($record->posts()->withTrashed()->get() as $post) {
                    BlogPost::withTrashed()->whereKey($post->id)->toBase()->update(['tags' => json_encode(array_map(fn ($t) => mb_strtolower($t) === mb_strtolower($old) ? $record->name : $t, $post->tags ?? []))]);
                }
            }
        });
        SitemapGenerator::markStale();

        return back()->with('toast', BlogAutomationController::toast(ucfirst($type).' saved.'));
    }

    public function destroy(string $type, int $id): RedirectResponse
    {
        $record = $this->model($type)->newQuery()->findOrFail($id);
        DB::transaction(function () use ($record, $type) {
            if ($type === 'category') {
                BlogPost::withTrashed()->where('blog_category_id', $record->id)->toBase()->update(['category' => null, 'blog_category_id' => null]);
            } else {
                foreach ($record->posts()->withTrashed()->get() as $post) {
                    BlogPost::withTrashed()->whereKey($post->id)->toBase()->update(['tags' => json_encode(array_values(array_filter($post->tags ?? [], fn ($t) => mb_strtolower($t) !== mb_strtolower($record->name))))]);
                }
            }
            $record->delete();
        });

        return back()->with('toast', BlogAutomationController::toast(ucfirst($type).' deleted. Its articles stay.'));
    }

    private function model(string $type): Model
    {
        return $type === 'category' ? new BlogCategory : new BlogTag;
    }

    /** @return array<string, mixed> */
    private function data(Request $request, string $type, ?Model $record = null): array
    {
        $table = $this->model($type)->getTable();
        $request->merge(['name' => trim((string) $request->input('name')), 'slug' => Str::slug((string) ($request->input('slug') ?: $request->input('name')))]);

        return $request->validate([
            'name' => ['required', 'string', 'max:'.($type === 'category' ? 80 : 60), Rule::unique($table, 'name')->ignore($record?->getKey())],
            'slug' => ['required', 'string', 'max:80', Rule::unique($table, 'slug')->ignore($record?->getKey())],
        ] + ($type === 'category' ? ['description' => ['nullable', 'string', 'max:320']] : []));
    }
}
