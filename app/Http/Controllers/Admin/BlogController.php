<?php

namespace App\Http\Controllers\Admin;

use App\Domain\Admin\Models\AuditLog;
use App\Domain\Admin\Services\Settings;
use App\Domain\Catalog\Models\Category;
use App\Domain\Content\Models\BlogPost;
use App\Domain\Content\Services\AutoBlogGenerator;
use App\Domain\Content\Services\SeoAnalyzer;
use App\Domain\Extraction\Services\ImageOptimizer;
use App\Http\Controllers\Controller;
use App\Support\Security\HtmlSanitizer;
use App\Support\Security\SvgSanitizer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Admin Blog Management + AI Auto-Blog & SEO Suite. */
class BlogController extends Controller
{
    public function index(Request $request, Settings $settings): Response
    {
        BlogPost::publishDueScheduled();

        $search = trim((string) $request->query('q', ''));
        $status = (string) $request->query('status', 'all');

        $posts = BlogPost::query()
            ->with('author:id,name')
            ->when($search !== '', fn ($q) => $q->where(function ($sub) use ($search) {
                $sub->where('title', 'ilike', "%{$search}%")
                    ->orWhere('focus_keyword', 'ilike', "%{$search}%")
                    ->orWhere('category', 'ilike', "%{$search}%");
            }))
            ->when(in_array($status, ['draft', 'scheduled', 'published'], true), fn ($q) => $q->where('status', $status))
            ->orderByDesc('created_at')
            ->paginate(20)
            ->withQueryString()
            ->through(fn (BlogPost $p) => [
                'id' => $p->id,
                'title' => $p->title,
                'slug' => $p->slug,
                'category' => $p->category,
                'status' => $p->status,
                'is_featured' => $p->is_featured,
                'is_ai_generated' => $p->is_ai_generated,
                'focus_keyword' => $p->focus_keyword,
                'seo_score' => $p->seo_score,
                'reading_time_minutes' => $p->reading_time_minutes,
                'views_count' => $p->views_count,
                'author' => $p->author?->name,
                'published_at' => $p->published_at?->toIso8601String(),
                'updated_at' => $p->updated_at?->toIso8601String(),
            ]);

        return Inertia::render('Admin/Blog/Index', [
            'posts' => $posts,
            'filters' => ['q' => $search, 'status' => $status],
            'categories' => Category::query()->orderBy('name')->get(['id', 'name', 'slug']),
            'autoblog' => [
                'enabled' => filter_var($settings->get('autoblog_enabled', false), FILTER_VALIDATE_BOOLEAN),
                'frequency' => (string) $settings->get('autoblog_frequency', 'weekly'),
                'format' => (string) $settings->get('autoblog_format', 'roundup'),
                'tone' => (string) $settings->get('autoblog_tone', 'authoritative and practical'),
                'auto_publish' => filter_var($settings->get('autoblog_auto_publish', false), FILTER_VALIDATE_BOOLEAN),
                'topics' => (string) $settings->get('autoblog_topics', ''),
                'last_run_at' => (string) $settings->get('autoblog_last_run_at', ''),
            ],
            'stats' => [
                'total' => BlogPost::query()->count(),
                'published' => BlogPost::query()->where('status', 'published')->count(),
                'drafts' => BlogPost::query()->where('status', 'draft')->count(),
                'avg_seo' => (int) round((float) (BlogPost::query()->avg('seo_score') ?? 0)),
            ],
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('Admin/Blog/Form', [
            'post' => null,
            'categories' => Category::query()->orderBy('name')->pluck('name')->all(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validatePost($request);
        $data['author_id'] = $request->user()->id;

        $post = BlogPost::query()->create($data);
        AuditLog::record($request->user(), 'blog.created', $post, ['slug' => $post->slug]);

        return redirect()->route('admin.blog.edit', $post)
            ->with('toast', ['id' => Str::random(8), 'message' => "Blog post \"{$post->title}\" created (SEO score {$post->seo_score}/100).", 'variant' => 'success']);
    }

    public function edit(BlogPost $post): Response
    {
        $analysis = SeoAnalyzer::analyze($post->toArray());

        return Inertia::render('Admin/Blog/Form', [
            'post' => [
                'id' => $post->id,
                'title' => $post->title,
                'slug' => $post->slug,
                'excerpt' => $post->excerpt ?? '',
                'content' => $post->content,
                'cover_image_url' => $post->cover_image_url ?? '',
                'category' => $post->category ?? '',
                'tags' => implode(', ', $post->tags ?? []),
                'status' => $post->status,
                'is_featured' => $post->is_featured,
                'is_ai_generated' => $post->is_ai_generated,
                'published_at' => $post->published_at?->format('Y-m-d\TH:i') ?? '',
                'meta_title' => $post->meta_title ?? '',
                'meta_description' => $post->meta_description ?? '',
                'focus_keyword' => $post->focus_keyword ?? '',
                'secondary_keywords' => implode(', ', $post->secondary_keywords ?? []),
                'canonical_url' => $post->canonical_url ?? '',
                'og_image_url' => $post->og_image_url ?? '',
                'noindex' => $post->noindex,
                'seo_score' => $analysis['score'],
                'seo_checks' => $analysis['checks'],
                'faq_schema' => $post->faq_schema ?? [],
            ],
            'categories' => Category::query()->orderBy('name')->pluck('name')->all(),
        ]);
    }

    public function update(Request $request, BlogPost $post): RedirectResponse
    {
        $data = $this->validatePost($request, $post->id);
        $post->update($data);
        AuditLog::record($request->user(), 'blog.updated', $post, ['slug' => $post->slug]);

        return redirect()->route('admin.blog.edit', $post)
            ->with('toast', ['id' => Str::random(8), 'message' => "Blog post saved (SEO score {$post->seo_score}/100).", 'variant' => 'success']);
    }

    public function destroy(Request $request, BlogPost $post): RedirectResponse
    {
        $title = $post->title;
        AuditLog::record($request->user(), 'blog.deleted', $post, ['slug' => $post->slug]);
        $post->delete();

        return redirect()->route('admin.blog.index')
            ->with('toast', ['id' => Str::random(8), 'message' => "Blog post \"{$title}\" deleted.", 'variant' => 'success']);
    }

    /** One-click AI SEO blog post generation from /admin/blog. */
    public function generateAi(Request $request, AutoBlogGenerator $generator): RedirectResponse
    {
        $validated = $request->validate([
            'topic' => ['nullable', 'string', 'max:220'],
            'focus_keyword' => ['nullable', 'string', 'max:120'],
            'format' => ['nullable', Rule::in(['roundup', 'guide', 'comparison', 'spotlight', 'trends'])],
            'tone' => ['nullable', 'string', 'max:120'],
            'category_id' => ['nullable', 'integer', 'exists:categories,id'],
            'auto_publish' => ['sometimes', 'boolean'],
        ]);

        $post = $generator->generate($validated, $request->user());
        AuditLog::record($request->user(), 'blog.ai_generated', $post, ['seo_score' => $post->seo_score]);

        return redirect()->route('admin.blog.edit', $post)
            ->with('toast', [
                'id' => Str::random(8),
                'message' => "AI SEO post generated (Score: {$post->seo_score}/100). Review & publish below!",
                'variant' => 'success',
            ]);
    }

    /** Inline AJAX image uploader for blog cover images and article body images (PNG/JPG/WebP/GIF/SVG up to 20 MB). */
    public function uploadImage(Request $request, ImageOptimizer $optimizer): JsonResponse
    {
        $maxKb = (int) config('submission.screenshot_max_kb', 20480);
        $request->validate([
            'file' => [
                'required',
                'file',
                'max:'.$maxKb,
                function (string $attribute, mixed $value, \Closure $fail): void {
                    if (! $value instanceof \Illuminate\Http\UploadedFile) {
                        $fail('Please upload a valid image file.');

                        return;
                    }
                    $ext = strtolower((string) $value->getClientOriginalExtension());
                    if (in_array($ext, ['php', 'phtml', 'phar', 'html', 'htm', 'js', 'mjs', 'sh', 'exe'], true)) {
                        $fail('Executable files are not allowed.');

                        return;
                    }
                    $mime = strtolower((string) $value->getMimeType());
                    $allowed = ['image/png', 'image/jpeg', 'image/webp', 'image/gif', 'image/svg+xml', 'image/svg', 'text/xml', 'application/xml', 'text/plain'];
                    if (! in_array($mime, $allowed, true) && $ext !== 'svg') {
                        $fail('Only PNG, JPEG, WebP, GIF, or SVG images are allowed.');
                    }
                },
            ],
        ]);

        $file = $request->file('file');
        $bytes = file_get_contents($file->getRealPath());
        if ($bytes === false || $bytes === '') {
            return response()->json(['message' => 'Could not read uploaded image.'], 422);
        }

        $ext = strtolower((string) $file->getClientOriginalExtension());
        $isSvg = $ext === 'svg' || SvgSanitizer::isSvg($bytes);

        if ($isSvg) {
            $clean = SvgSanitizer::sanitize($bytes);
            if ($clean === null) {
                return response()->json(['message' => 'Invalid or unsafe SVG file.'], 422);
            }
            $outBytes = $clean;
            $outExt = 'svg';
        } else {
            try {
                $opt = $optimizer->optimize($bytes, 'screenshot');
                $outBytes = $opt->bytes;
                $outExt = 'webp';
            } catch (\Throwable) {
                // Fallback if WebP encoder is unavailable on host PHP: validate raster image & store original format.
                $info = @getimagesizefromstring($bytes);
                $detectedMime = is_array($info) ? strtolower((string) ($info['mime'] ?? '')) : '';
                $outExt = match ($detectedMime) {
                    'image/png' => 'png',
                    'image/jpeg' => 'jpg',
                    'image/webp' => 'webp',
                    'image/gif' => 'gif',
                    default => null,
                };
                if ($outExt === null) {
                    return response()->json(['message' => 'Image could not be processed. Try a PNG, JPEG, WebP, GIF, or SVG file.'], 422);
                }
                $outBytes = $bytes;
            }
        }

        $filename = 'img-'.bin2hex(random_bytes(8)).'.'.$outExt;
        $disk = Storage::disk((string) config('screenshots.disk', 'local'));
        $disk->put("blog/{$filename}", $outBytes);

        return response()->json([
            'url' => "/media/blog/{$filename}",
            'message' => 'Image uploaded.',
        ]);
    }

    /** Save Auto-Blog scheduler settings. */
    public function updateAutoBlog(Request $request, Settings $settings): RedirectResponse
    {
        $validated = $request->validate([
            'enabled' => ['required', 'boolean'],
            'frequency' => ['required', Rule::in(['daily', 'every_3_days', 'weekly'])],
            'format' => ['required', Rule::in(['roundup', 'guide', 'comparison', 'spotlight', 'trends'])],
            'tone' => ['nullable', 'string', 'max:120'],
            'auto_publish' => ['required', 'boolean'],
            'topics' => ['nullable', 'string', 'max:5000'],
        ]);

        $settings->set('autoblog_enabled', $validated['enabled']);
        $settings->set('autoblog_frequency', $validated['frequency']);
        $settings->set('autoblog_format', $validated['format']);
        $settings->set('autoblog_tone', trim((string) ($validated['tone'] ?? 'authoritative and practical')));
        $settings->set('autoblog_auto_publish', $validated['auto_publish']);
        $settings->set('autoblog_topics', (string) ($validated['topics'] ?? ''));

        return back()->with('toast', ['id' => Str::random(8), 'message' => 'Auto-Blog SEO schedule updated.', 'variant' => 'success']);
    }

    /** @return array<string, mixed> */
    private function validatePost(Request $request, ?int $ignoreId = null): array
    {
        $rawSlug = trim((string) $request->input('slug', ''));
        $normalizedSlug = Str::slug($rawSlug !== '' ? $rawSlug : (string) $request->input('title', ''));
        $request->merge(['slug' => $normalizedSlug]);

        $validated = $request->validate([
            'title' => ['required', 'string', 'max:240'],
            'slug' => [
                'required',
                'string',
                'max:180',
                'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/',
                Rule::unique('blog_posts', 'slug')->ignore($ignoreId),
            ],
            'excerpt' => ['nullable', 'string', 'max:600'],
            'content' => ['required', 'string', 'max:250000'],
            'cover_image_url' => ['nullable', 'string', 'max:500', 'regex:/^(https?:\/\/|\/media\/)/i'],
            'category' => ['nullable', 'string', 'max:80'],
            'tags' => ['nullable', 'string', 'max:500'],
            'status' => ['required', Rule::in(['draft', 'scheduled', 'published'])],
            'is_featured' => ['sometimes', 'boolean'],
            'published_at' => ['nullable', 'date'],
            'meta_title' => ['nullable', 'string', 'max:160'],
            'meta_description' => ['nullable', 'string', 'max:320'],
            'focus_keyword' => ['nullable', 'string', 'max:120'],
            'secondary_keywords' => ['nullable', 'string', 'max:500'],
            'canonical_url' => ['nullable', 'url', 'max:500'],
            'og_image_url' => ['nullable', 'string', 'max:500', 'regex:/^(https?:\/\/|\/media\/)/i'],
            'noindex' => ['sometimes', 'boolean'],
            'faq_schema' => ['nullable', 'array', 'max:15'],
            'faq_schema.*.question' => ['required_with:faq_schema', 'string', 'max:300'],
            'faq_schema.*.answer' => ['required_with:faq_schema', 'string', 'max:1500'],
        ]);

        if (HtmlSanitizer::looksLikeHtml($validated['content'])) {
            $validated['content'] = HtmlSanitizer::sanitize($validated['content']);
        }

        $parseList = static fn (?string $raw): array => array_values(array_unique(array_filter(array_map('trim', explode(',', (string) $raw)))));

        $validated['tags'] = $parseList($validated['tags'] ?? '');
        $validated['secondary_keywords'] = $parseList($validated['secondary_keywords'] ?? '');
        $validated['faq_schema'] = array_values(array_filter($validated['faq_schema'] ?? [], fn ($f) => ! empty($f['question']) && ! empty($f['answer'])));

        if ($validated['status'] === 'published' && empty($validated['published_at'])) {
            $validated['published_at'] = now();
        }

        $analysis = SeoAnalyzer::analyze($validated);
        $validated['seo_score'] = $analysis['score'];
        $validated['reading_time_minutes'] = $analysis['reading_time_minutes'];

        return $validated;
    }
}
