<?php

namespace App\Http\Controllers;

use App\Domain\Content\Models\BlogPost;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Public Blog index (/blog) and article detail (/blog/{slug}) with full SEO & JSON-LD metadata. */
class BlogController extends Controller
{
    public function index(Request $request): Response
    {
        BlogPost::publishDueScheduled();

        $search = trim((string) $request->query('q', ''));
        $category = trim((string) $request->query('category', ''));

        $base = BlogPost::query()->published()->with('author:id,name');

        $featured = ($search === '' && $category === '')
            ? (clone $base)->where('is_featured', true)->orderByDesc('published_at')->first()
            : null;

        $posts = (clone $base)
            ->when($featured !== null, fn ($q) => $q->where('id', '!=', $featured->id))
            ->when($search !== '', fn ($q) => $q->where(function ($sub) use ($search) {
                $sub->where('title', 'ilike', "%{$search}%")
                    ->orWhere('excerpt', 'ilike', "%{$search}%")
                    ->orWhere('focus_keyword', 'ilike', "%{$search}%");
            }))
            ->when($category !== '', fn ($q) => $q->where('category', $category))
            ->orderByDesc('published_at')
            ->orderByDesc('id')
            ->paginate(12)
            ->withQueryString()
            ->through(fn (BlogPost $p) => $this->card($p));

        $categories = BlogPost::query()
            ->published()
            ->whereNotNull('category')
            ->where('category', '!=', '')
            ->distinct()
            ->orderBy('category')
            ->pluck('category')
            ->values()
            ->all();

        return Inertia::render('Blog/Index', [
            'featured' => $featured ? $this->card($featured) : null,
            'posts' => $posts,
            'categories' => $categories,
            'filters' => ['q' => $search, 'category' => $category],
        ]);
    }

    public function show(Request $request, string $slug): Response
    {
        BlogPost::publishDueScheduled();

        $isAdmin = (bool) $request->user()?->hasAnyRole(['admin', 'super_admin']);

        $post = BlogPost::query()
            ->when(! $isAdmin, fn ($q) => $q->published())
            ->with('author:id,name')
            ->where('slug', $slug)
            ->firstOrFail();

        $post->increment('views_count');

        $related = BlogPost::query()
            ->published()
            ->where('id', '!=', $post->id)
            ->when($post->category, fn ($q) => $q->where('category', $post->category))
            ->orderByDesc('published_at')
            ->limit(3)
            ->get()
            ->map(fn (BlogPost $p) => $this->card($p))
            ->values()
            ->all();

        $canonical = $post->canonical_url ?: url('/blog/'.$post->slug);
        $metaTitle = $post->meta_title ?: $post->title;
        $metaDescription = $post->meta_description ?: ($post->excerpt ?: '');

        $jsonLd = [
            '@context' => 'https://schema.org',
            '@type' => 'BlogPosting',
            'headline' => $metaTitle,
            'description' => $metaDescription,
            'url' => $canonical,
            'datePublished' => ($post->published_at ?? $post->created_at)?->toIso8601String(),
            'dateModified' => $post->updated_at?->toIso8601String(),
            'author' => [
                '@type' => 'Person',
                'name' => $post->author?->name ?? config('app.name'),
            ],
            'publisher' => [
                '@type' => 'Organization',
                'name' => config('app.name'),
            ],
        ];
        if ($post->og_image_url ?: $post->cover_image_url) {
            $jsonLd['image'] = $post->og_image_url ?: $post->cover_image_url;
        }
        if ($post->focus_keyword) {
            $jsonLd['keywords'] = implode(', ', array_filter(array_merge([$post->focus_keyword], $post->secondary_keywords ?? [])));
        }

        return Inertia::render('Blog/Show', [
            'post' => [
                'id' => $post->id,
                'title' => $post->title,
                'slug' => $post->slug,
                'excerpt' => $post->excerpt,
                'content' => $post->content,
                'cover_image_url' => $post->cover_image_url,
                'category' => $post->category,
                'tags' => $post->tags ?? [],
                'reading_time_minutes' => $post->reading_time_minutes,
                'views_count' => $post->views_count,
                'author' => $post->author?->name ?? config('app.name'),
                'published_at' => ($post->published_at ?? $post->created_at)?->toIso8601String(),
                'updated_at' => $post->updated_at?->toIso8601String(),
                'faq_schema' => $post->faq_schema ?? [],
                'seo' => [
                    'meta_title' => $metaTitle,
                    'meta_description' => $metaDescription,
                    'focus_keyword' => $post->focus_keyword,
                    'canonical_url' => $canonical,
                    'og_image_url' => $post->og_image_url ?: $post->cover_image_url,
                    'noindex' => $post->noindex,
                    'json_ld' => $jsonLd,
                ],
            ],
            'related' => $related,
            // Read by SeoMeta for the server-rendered head (the page keeps post.seo for its own use).
            'seo' => [
                'title' => $metaTitle,
                'description' => $metaDescription,
                'canonical' => $canonical,
                'noindex' => (bool) $post->noindex,
                'type' => 'article',
                'image' => $post->og_image_url ?: $post->cover_image_url,
                'json_ld' => $jsonLd,
                'breadcrumbs' => [
                    ['name' => 'Home', 'url' => url('/')],
                    ['name' => 'Blog', 'url' => url('/blog')],
                    ['name' => $post->title, 'url' => $canonical],
                ],
            ],
        ]);
    }

    /** @return array<string, mixed> */
    private function card(BlogPost $p): array
    {
        return [
            'id' => $p->id,
            'title' => $p->title,
            'slug' => $p->slug,
            'excerpt' => $p->excerpt,
            'cover_image_url' => $p->cover_image_url,
            'category' => $p->category,
            'tags' => $p->tags ?? [],
            'reading_time_minutes' => $p->reading_time_minutes,
            'author' => $p->author?->name ?? config('app.name'),
            'published_at' => ($p->published_at ?? $p->created_at)?->toIso8601String(),
        ];
    }
}
