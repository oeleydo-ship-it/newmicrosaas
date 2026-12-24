<?php

namespace App\Http\Controllers;

use App\Domain\Content\Models\BlogCategory;
use App\Domain\Content\Models\BlogPost;
use App\Domain\Content\Models\BlogTag;
use App\Support\Seo\PageTitle;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

/** Public Blog index (/blog) and article detail (/blog/{slug}) with full SEO & JSON-LD metadata. */
class BlogController extends Controller
{
    public function index(Request $request): Response
    {
        $search = trim((string) $request->query('q', ''));
        $category = trim((string) $request->query('category', ''));
        $tag = trim((string) $request->query('tag', ''));
        $tagName = $tag === '' ? null : BlogTag::query()->where('slug', $tag)->value('name');

        $base = BlogPost::query()->published()->with('author:id,name');

        $featured = ($search === '' && $category === '' && $tag === '')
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
            ->when($tag !== '', fn ($q) => $q->whereHas('blogTags', fn ($t) => $t->where('slug', $tag)))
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
            'filters' => ['q' => $search, 'category' => $category, 'tag' => $tag, 'tag_name' => $tagName],
            'tags' => BlogTag::query()->withCount(['posts' => fn ($q) => $q->where('status', 'published')])->whereHas('posts', fn ($q) => $q->where('status', 'published'))
                ->orderByDesc('posts_count')->orderBy('name')->limit(20)->get()->map(fn (BlogTag $t) => ['name' => $t->name, 'slug' => $t->slug])->all(),
            // Category pages are real landing pages; thin tag and empty pages stay out of the index.
            'seo' => array_filter([
                'title' => match (true) { $category !== '' => PageTitle::fit("{$category} articles and guides"), $tagName !== null => "Articles tagged {$tagName}", default => 'Blog: AI & SaaS Guides and Comparisons' },
                'description' => ($category !== '' ? BlogCategory::query()->where('name', $category)->value('description') : null)
                    ?: ($category !== '' ? "Guides and articles about {$category} from the ".config('app.name').' blog.' : 'Guides, comparisons and product insights from the '.config('app.name').' blog.'),
                'noindex' => $search !== '' || $tag !== '' || ($category !== '' && $posts->total() === 0) ?: null,
            ]),
        ]);
    }

    public function show(Request $request, string $slug): Response
    {
        $isAdmin = (bool) $request->user()?->hasAnyRole(['admin', 'super_admin']);

        $post = BlogPost::query()
            ->when(! $isAdmin, fn ($q) => $q->published())
            ->with('author:id,name')
            ->where('slug', $slug)
            ->firstOrFail();

        $this->countView($request, $post, $isAdmin);

        $related = $this->related($post);

        $canonical = $post->canonical_url ?: url('/blog/'.$post->slug);
        $metaTitle = PageTitle::extend(PageTitle::editorial($post->meta_title, $post->title), $post->excerpt);
        $metaDescription = $post->meta_description ?: ($post->excerpt ?: '');

        $jsonLd = [
            '@context' => 'https://schema.org',
            '@type' => 'BlogPosting',
            'headline' => $post->title,
            'description' => $metaDescription,
            'url' => $canonical,
            'datePublished' => ($post->published_at ?? $post->created_at)?->toIso8601String(),
            'dateModified' => $post->updated_at?->toIso8601String(),
            // Without a named author the site itself is responsible for the text.
            'author' => $post->author ? ['@type' => 'Person', 'name' => $post->author->name] : ['@type' => 'Organization', 'name' => config('app.name'), 'url' => url('/')],
            'mainEntityOfPage' => ['@type' => 'WebPage', '@id' => $canonical],
            'publisher' => [
                '@type' => 'Organization',
                'name' => config('app.name'),
            ],
        ];
        if ($post->og_image_url ?: $post->cover_image_url) {
            $jsonLd['image'] = url($post->og_image_url ?: $post->cover_image_url);
        }
        if ($post->category) {
            $jsonLd['articleSection'] = $post->category;
        }
        if ($post->focus_keyword) {
            $jsonLd['keywords'] = implode(', ', array_filter(array_merge([$post->focus_keyword], $post->secondary_keywords ?? [])));
        }

        $structured = [$jsonLd];
        if (($post->faq_schema ?? []) !== []) {
            $structured[] = ['@context' => 'https://schema.org', '@type' => 'FAQPage', 'mainEntity' => array_map(fn (array $f) => [
                '@type' => 'Question', 'name' => $f['question'], 'acceptedAnswer' => ['@type' => 'Answer', 'text' => $f['answer']],
            ], $post->faq_schema)];
        }

        return Inertia::render('Blog/Show', [
            'post' => [
                'id' => $post->id,
                'title' => $post->title,
                'slug' => $post->slug,
                'excerpt' => $post->excerpt,
                'content' => $post->content,
                'cover_image_url' => $post->cover_image_url,
                'cover_image_alt' => $post->cover_image_alt ?: $post->title,
                'status' => $post->status,
                'category' => $post->category,
                'tags' => $post->blogTags()->orderBy('name')->get(['blog_tags.id', 'name', 'slug'])->map(fn (BlogTag $t) => ['name' => $t->name, 'slug' => $t->slug])->all(),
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
                'noindex' => $post->noindex || $post->status !== 'published',
                'type' => 'article',
                'image' => $post->og_image_url ?: $post->cover_image_url,
                'json_ld' => $structured,
                'breadcrumbs' => [
                    ['name' => 'Home', 'url' => url('/')],
                    ['name' => 'Blog', 'url' => url('/blog')],
                    ['name' => $post->title, 'url' => $canonical],
                ],
            ],
        ]);
    }

    /** Counted without touching updated_at, which search engines read as "modified". Staff, bots and prefetches do not count. */
    private function countView(Request $request, BlogPost $post, bool $isAdmin): void
    {
        $agent = (string) $request->userAgent();
        if ($isAdmin || $post->status !== 'published' || $agent === '' || $request->header('Purpose') === 'prefetch' || preg_match('/bot|crawl|spider|slurp|preview|headless|lighthouse|monitor|curl|wget|python|externalhit/i', $agent)) {
            return;
        }
        BlogPost::query()->whereKey($post->id)->toBase()->increment('views_count');
        DB::table('blog_post_daily_views')->upsert(['blog_post_id' => $post->id, 'date' => now()->toDateString(), 'views' => 1], ['blog_post_id', 'date'], ['views' => DB::raw('blog_post_daily_views.views + 1')]);
        $post->views_count++;
        $post->syncOriginal();
    }

    /** Most shared tags first, then the same category, then the newest. @return list<array<string, mixed>> */
    private function related(BlogPost $post): array
    {
        $tags = $post->blogTags()->pluck('blog_tags.id')->all();

        return BlogPost::query()->published()->with('author:id,name')->whereKeyNot($post->id)
            ->withCount(['blogTags as shared_tags' => fn ($q) => $q->whereIn('blog_tags.id', $tags)])
            ->orderByDesc('shared_tags')->orderByRaw('(blog_category_id is not distinct from ?) desc', [$post->blog_category_id])->orderByDesc('published_at')
            ->limit(3)->get()->map(fn (BlogPost $p) => $this->card($p))->all();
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
            'cover_image_alt' => $p->cover_image_alt ?: $p->title,
            'category' => $p->category,
            'tags' => $p->tags ?? [],
            'reading_time_minutes' => $p->reading_time_minutes,
            'author' => $p->author?->name ?? config('app.name'),
            'published_at' => ($p->published_at ?? $p->created_at)?->toIso8601String(),
        ];
    }
}
