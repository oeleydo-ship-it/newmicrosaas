<?php

namespace App\Http\Controllers\Admin;

use App\Domain\Admin\Models\AuditLog;
use App\Domain\Content\Models\Page;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Super Admin / Admin CMS Page Management with full SEO controls. */
class PageController extends Controller
{
    public function index(Request $request): Response
    {
        $search = trim((string) $request->query('q', ''));
        $status = (string) $request->query('status', 'all');

        $pages = Page::query()
            ->with('author:id,name')
            ->when($search !== '', fn ($q) => $q->where(function ($sub) use ($search) {
                $sub->where('title', 'ilike', "%{$search}%")
                    ->orWhere('slug', 'ilike', "%{$search}%");
            }))
            ->when(in_array($status, ['draft', 'published'], true), fn ($q) => $q->where('status', $status))
            ->orderBy('sort_order')
            ->orderByDesc('updated_at')
            ->paginate(20)
            ->withQueryString()
            ->through(fn (Page $p) => [
                'id' => $p->id,
                'title' => $p->title,
                'slug' => $p->slug,
                'public_url' => $p->publicUrl(),
                'status' => $p->status,
                'show_in_nav' => $p->show_in_nav,
                'show_in_footer' => $p->show_in_footer,
                'footer_group' => $p->footer_group,
                'meta_title' => $p->meta_title,
                'meta_description' => $p->meta_description,
                'noindex' => $p->noindex,
                'author' => $p->author?->name,
                'updated_at' => $p->updated_at?->toIso8601String(),
                'published_at' => $p->published_at?->toIso8601String(),
            ]);

        return Inertia::render('Admin/Pages/Index', [
            'pages' => $pages,
            'filters' => ['q' => $search, 'status' => $status],
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('Admin/Pages/Form', [
            'page' => null,
            'footer_groups' => app(\App\Domain\Content\Services\FooterNavigation::class)->columnTitles(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validatePage($request);
        $data['author_id'] = $request->user()->id;
        if ($data['status'] === 'published' && empty($data['published_at'])) {
            $data['published_at'] = now();
        }

        $page = Page::query()->create($data);
        AuditLog::record($request->user(), 'page.created', $page, ['slug' => $page->slug]);

        return redirect()->route('admin.pages.index')
            ->with('toast', ['id' => Str::random(8), 'message' => "Page \"{$page->title}\" created.", 'variant' => 'success']);
    }

    public function edit(Page $page): Response
    {
        return Inertia::render('Admin/Pages/Form', [
            'page' => [
                'id' => $page->id,
                'title' => $page->title,
                'slug' => $page->slug,
                'excerpt' => $page->excerpt ?? '',
                'content' => $page->content,
                'status' => $page->status,
                'meta_title' => $page->meta_title ?? '',
                'meta_description' => $page->meta_description ?? '',
                'meta_keywords' => $page->meta_keywords ?? '',
                'canonical_url' => $page->canonical_url ?? '',
                'og_image_url' => $page->og_image_url ?? '',
                'noindex' => $page->noindex,
                'show_in_nav' => $page->show_in_nav,
                'show_in_footer' => $page->show_in_footer,
                'footer_group' => $page->footer_group,
                'sort_order' => $page->sort_order,
                'public_url' => $page->publicUrl(),
            ],
            'footer_groups' => app(\App\Domain\Content\Services\FooterNavigation::class)->columnTitles(),
        ]);
    }

    public function update(Request $request, Page $page): RedirectResponse
    {
        $data = $this->validatePage($request, $page->id);
        if ($data['status'] === 'published' && $page->published_at === null) {
            $data['published_at'] = now();
        }

        $page->update($data);
        AuditLog::record($request->user(), 'page.updated', $page, ['slug' => $page->slug]);

        return redirect()->route('admin.pages.index')
            ->with('toast', ['id' => Str::random(8), 'message' => "Page \"{$page->title}\" saved.", 'variant' => 'success']);
    }

    public function destroy(Request $request, Page $page): RedirectResponse
    {
        $title = $page->title;
        AuditLog::record($request->user(), 'page.deleted', $page, ['slug' => $page->slug]);
        $page->delete();

        return redirect()->route('admin.pages.index')
            ->with('toast', ['id' => Str::random(8), 'message' => "Page \"{$title}\" deleted.", 'variant' => 'success']);
    }

    /** @return array<string, mixed> */
    private function validatePage(Request $request, ?int $ignoreId = null): array
    {
        $rawSlug = trim((string) $request->input('slug', ''));
        $normalizedSlug = Str::slug($rawSlug !== '' ? $rawSlug : (string) $request->input('title', ''));
        $request->merge(['slug' => $normalizedSlug]);

        return $request->validate([
            'title' => ['required', 'string', 'max:200'],
            'slug' => [
                'required',
                'string',
                'max:160',
                'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/',
                Rule::unique('pages', 'slug')->ignore($ignoreId),
            ],
            'excerpt' => ['nullable', 'string', 'max:500'],
            'content' => ['required', 'string', 'max:200000'],
            'status' => ['required', Rule::in(['draft', 'published'])],
            'meta_title' => ['nullable', 'string', 'max:160'],
            'meta_description' => ['nullable', 'string', 'max:320'],
            'meta_keywords' => ['nullable', 'string', 'max:320'],
            'canonical_url' => ['nullable', 'url', 'max:500'],
            'og_image_url' => ['nullable', 'url', 'max:500'],
            'noindex' => ['sometimes', 'boolean'],
            'show_in_nav' => ['sometimes', 'boolean'],
            'show_in_footer' => ['sometimes', 'boolean'],
            'footer_group' => ['required', Rule::in(['Explore', 'Community', 'Company', 'Legal'])],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:9999'],
        ]);
    }
}
