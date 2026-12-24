<?php

namespace App\Http\Controllers;

use App\Domain\Content\Models\Page;
use App\Support\Seo\PageTitle;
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
        // About, privacy and terms fall back to the text of the built-in page they replace.
        $summary = $page->excerpt ?: (config('page_seo')['Static/'.ucfirst($page->slug)]['description'] ?? null);
        $metaTitle = PageTitle::extend(PageTitle::editorial($page->meta_title, $page->title), $summary);
        $metaDescription = $page->meta_description ?: $summary;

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
                    'meta_title' => $metaTitle,
                    'meta_description' => $metaDescription,
                    'meta_keywords' => $page->meta_keywords,
                    'canonical_url' => $page->canonical_url ?: url($page->publicUrl()),
                    'og_image_url' => $page->og_image_url,
                    'noindex' => $page->noindex,
                ],
            ],
            'seo' => [
                'title' => $metaTitle,
                'description' => $metaDescription,
                'canonical' => $page->canonical_url ?: url($page->publicUrl()),
                'noindex' => (bool) $page->noindex,
                'image' => $page->og_image_url,
            ],
        ]);
    }
}
