<?php

namespace App\Http\Controllers\Admin;

use App\Domain\Admin\Models\AuditLog;
use App\Domain\Catalog\Models\Category;
use App\Domain\Content\Automation\Ai\AiGateway;
use App\Domain\Content\Automation\ArticleHtml;
use App\Domain\Content\Automation\BlogPublisher;
use App\Domain\Content\Automation\GenerationRuns;
use App\Domain\Content\Jobs\RegenerateBlogSectionJob;
use App\Domain\Content\Models\BlogAutomationSettings;
use App\Domain\Content\Models\BlogCategory;
use App\Domain\Content\Models\BlogGenerationRun;
use App\Domain\Content\Models\BlogPost;
use App\Domain\Content\Services\SeoAnalyzer;
use App\Domain\Extraction\Services\ImageOptimizer;
use App\Http\Controllers\Controller;
use App\Support\Security\HtmlSanitizer;
use App\Support\Security\SvgSanitizer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** Blog posts in the admin. The automation around them is in BlogAutomationController and BlogCalendarController. */
class BlogController extends Controller
{
    public function index(Request $request): Response
    {
        $search = trim((string) $request->query('q', ''));
        $status = (string) $request->query('status', 'all');

        $posts = BlogPost::query()
            ->with('author:id,name')
            ->when($search !== '', fn ($q) => $q->where(function ($sub) use ($search) {
                $sub->where('title', 'ilike', "%{$search}%")
                    ->orWhere('focus_keyword', 'ilike', "%{$search}%")
                    ->orWhere('category', 'ilike', "%{$search}%");
            }))
            ->when(in_array($status, ['draft', 'review', 'scheduled', 'published'], true), fn ($q) => $q->where('status', $status))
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
                'problems' => count(array_filter($p->validation['checks'] ?? [], fn ($c) => $c['status'] === 'fail')),
                'author' => $p->author?->name,
                'published_at' => $p->published_at?->toIso8601String(),
                'updated_at' => $p->updated_at?->toIso8601String(),
            ]);

        return Inertia::render('Admin/Blog/Index', [
            'posts' => $posts,
            'filters' => ['q' => $search, 'status' => $status],
            'stats' => [
                'total' => BlogPost::query()->count(),
                'published' => BlogPost::query()->where('status', 'published')->count(),
                'drafts' => BlogPost::query()->where('status', 'draft')->count(),
                'review' => BlogPost::query()->where('status', 'review')->count(),
                'avg_seo' => (int) round((float) (BlogPost::query()->avg('seo_score') ?? 0)),
            ],
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('Admin/Blog/Form', [
            'post' => null,
            'categories' => self::categories(),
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
        $run = BlogGenerationRun::query()->where(['kind' => 'section', 'blog_post_id' => $post->id])->latest('id')->first();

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
                'cover_image_alt' => $post->cover_image_alt ?? '',
                'validation' => $post->validation,
                'planned_at' => $post->schedule?->publish_at?->toIso8601String(),
                'sections' => array_map(fn (array $s) => $s['heading'] ?? 'Introduction', ArticleHtml::sections(RegenerateBlogSectionJob::html($post))),
                'section_run' => $run === null ? null : ['id' => $run->id, 'status' => $run->status, 'error' => $run->error_message],
            ],
            'categories' => self::categories(),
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

    /** Approve a finished article: now, at a chosen time, or at its planned time. */
    public function approve(Request $request, BlogPost $post, BlogPublisher $publisher): RedirectResponse
    {
        $data = $request->validate(['publish' => ['required', Rule::in(['planned', 'now', 'at'])], 'at' => ['required_if:publish,at', 'nullable', 'date', 'after:now']]);
        $post = $publisher->approve($post, $request->user(), match ($data['publish']) {
            'now' => now(), 'at' => Carbon::parse($data['at']), default => null,
        });
        AuditLog::record($request->user(), 'blog.approved', $post, ['slug' => $post->slug]);

        return back()->with('toast', BlogAutomationController::toast($post->published_at?->isFuture() ? 'Approved. It will be published at the scheduled time.' : 'Approved. It is being published now.'));
    }

    /** The same action for several posts. */
    public function bulk(Request $request, BlogPublisher $publisher): RedirectResponse
    {
        $data = $request->validate(['action' => ['required', Rule::in(['approve', 'publish', 'unpublish', 'delete'])], 'ids' => ['required', 'array', 'max:100'], 'ids.*' => ['integer']]);
        $posts = BlogPost::query()->whereKey($data['ids'])->get();
        foreach ($posts as $post) {
            match ($data['action']) {
                'approve' => $publisher->approve($post, $request->user()),
                'publish' => $publisher->approve($post, $request->user(), now()),
                'unpublish' => $post->update(['status' => $post->validation ? 'review' : 'draft', 'published_at' => null]),
                'delete' => $post->delete(),
            };
            AuditLog::record($request->user(), 'blog.bulk_'.$data['action'], $post, ['slug' => $post->slug]);
        }

        return back()->with('toast', BlogAutomationController::toast($posts->count().' '.Str::plural('post', $posts->count()).' updated.'));
    }

    /** Let the AI rewrite one section; the result is saved into the article. */
    public function regenerateSection(Request $request, BlogPost $post, GenerationRuns $runs): RedirectResponse
    {
        $data = $request->validate(['section' => ['required', 'integer', 'min:0', 'max:100'], 'instructions' => ['nullable', 'string', 'max:1000']]);
        if (AiGateway::apiKey(BlogAutomationSettings::current()->provider) === '') {
            throw ValidationException::withMessages(['section' => 'No API key is set for the AI provider.']);
        }
        $run = $runs->startSection($post, $data['section'], (string) ($data['instructions'] ?? ''), $request->user());

        return back()->with('toast', $run ? BlogAutomationController::toast('Rewriting the section. The page updates when it is done.') : BlogAutomationController::toast('A section of this article is already being rewritten.', 'error'));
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
            'cover_image_alt' => ['nullable', 'string', 'max:200'],
            'category' => ['nullable', 'string', 'max:80'],
            'tags' => ['nullable', 'string', 'max:500'],
            'status' => ['required', Rule::in(['draft', 'review', 'scheduled', 'published'])],
            'is_featured' => ['sometimes', 'boolean'],
            'published_at' => ['nullable', 'date', 'required_if:status,scheduled'],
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

    /** @return list<string> blog categories first, then the directory's as suggestions */
    private static function categories(): array
    {
        return BlogCategory::query()->orderBy('name')->pluck('name')->merge(Category::query()->orderBy('name')->pluck('name'))->unique()->values()->all();
    }
}
