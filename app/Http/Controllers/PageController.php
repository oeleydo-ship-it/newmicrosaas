<?php

namespace App\Http\Controllers;

use App\Domain\Content\Models\Page;
use Inertia\Inertia;
use Inertia\Response;

/** Public renderer for CMS-managed pages (/p/{slug} and optional /about, /privacy, /terms overrides). */
class PageController extends Controller
{
    public function show(string $slug): Response
    {
        $page = Page::query()
            ->published()
            ->where('slug', $slug)
            ->firstOrFail();

        return $this->renderPage($page);
    }

    public function renderPage(Page $page): Response
    {
        return Inertia::render('Cms/Show', [
            'page' => [
                'id' => $page->id,
                'title' => $page->title,
                'slug' => $page->slug,
                'excerpt' => $page->excerpt,
                'content' => $page->content,
                'updated_at' => $page->updated_at?->toIso8601String(),
                'published_at' => $page->published_at?->toIso8601String(),
                'seo' => [
                    'meta_title' => $page->meta_title ?: $page->title,
                    'meta_description' => $page->meta_description ?: $page->excerpt,
                    'meta_keywords' => $page->meta_keywords,
                    'canonical_url' => $page->canonical_url ?: url($page->publicUrl()),
                    'og_image_url' => $page->og_image_url,
                    'noindex' => $page->noindex,
                ],
            ],
            'seo' => [
                'title' => $page->meta_title ?: $page->title,
                'description' => $page->meta_description ?: $page->excerpt,
                'canonical' => $page->canonical_url ?: url($page->publicUrl()),
                'noindex' => (bool) $page->noindex,
                'image' => $page->og_image_url,
            ],
        ]);
    }
}
