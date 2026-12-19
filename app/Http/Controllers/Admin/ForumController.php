<?php

namespace App\Http\Controllers\Admin;

use App\Domain\Admin\Models\AuditLog;
use App\Domain\Admin\Services\Settings;
use App\Domain\Catalog\Models\Redirect;
use App\Domain\Forum\Models\ForumComment;
use App\Domain\Forum\Models\ForumFlag;
use App\Domain\Forum\Models\ForumPost;
use App\Domain\Forum\Models\ForumTopic;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Admin Forum Management:
 * - Forum Categories / Topics CRUD
 * - Spam & Flagged Posts / Comments moderation queue
 * - Forum Settings & Anti-Spam controls
 */
class ForumController extends Controller
{
    public function index(Request $request, Settings $settings): Response
    {
        $topics = ForumTopic::query()
            ->withCount('posts')
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get()
            ->map(fn (ForumTopic $t) => [
                'id' => $t->id,
                'name' => $t->name,
                'slug' => $t->slug,
                'description' => $t->description ?? '',
                'sort_order' => (int) $t->sort_order,
                'posts_count' => (int) $t->posts_count,
            ])
            ->values()
            ->all();

        $flagStatus = in_array($request->query('flag_status'), ['open', 'resolved', 'dismissed', 'all'], true)
            ? (string) $request->query('flag_status')
            : 'open';

        $rawFlags = ForumFlag::query()
            ->with(['reporter:id,name', 'reviewer:id,name'])
            ->when($flagStatus !== 'all', fn ($q) => $q->where('status', $flagStatus))
            ->orderByDesc('created_at')
            ->limit(100)
            ->get();

        $postIds = $rawFlags->where('flaggable_type', 'post')->pluck('flaggable_id')->unique()->all();
        $commentIds = $rawFlags->where('flaggable_type', 'comment')->pluck('flaggable_id')->unique()->all();

        $postsById = $postIds !== []
            ? ForumPost::withTrashed()->whereIn('id', $postIds)->with('author:id,name')->get()->keyBy('id')
            : collect();
        $commentsById = $commentIds !== []
            ? ForumComment::withTrashed()->whereIn('id', $commentIds)->with(['author:id,name', 'post:id,slug,title'])->get()->keyBy('id')
            : collect();

        $flags = $rawFlags->map(function (ForumFlag $f) use ($postsById, $commentsById) {
            $target = null;
            if ($f->flaggable_type === 'post') {
                $p = $postsById->get($f->flaggable_id);
                if ($p) {
                    $target = [
                        'title' => $p->title,
                        'excerpt' => Str::limit(strip_tags((string) $p->body), 180),
                        'author' => $p->author?->name ?? 'Unknown',
                        'url' => "/forum/{$p->slug}",
                        'is_hidden' => $p->hidden_at !== null,
                        'is_deleted' => $p->trashed(),
                    ];
                }
            } else {
                $c = $commentsById->get($f->flaggable_id);
                if ($c) {
                    $target = [
                        'title' => $c->post ? "Comment on: {$c->post->title}" : 'Forum comment',
                        'excerpt' => Str::limit(strip_tags((string) $c->body), 180),
                        'author' => $c->author?->name ?? 'Unknown',
                        'url' => $c->post ? "/forum/{$c->post->slug}" : '/forum',
                        'is_hidden' => $c->hidden_at !== null,
                        'is_deleted' => $c->trashed(),
                    ];
                }
            }

            return [
                'id' => $f->id,
                'flaggable_type' => $f->flaggable_type,
                'flaggable_id' => $f->flaggable_id,
                'reason' => $f->reason,
                'reason_label' => ForumFlag::REASONS[$f->reason] ?? $f->reason,
                'details' => $f->details,
                'status' => $f->status,
                'reporter' => $f->reporter?->name ?? 'Unknown',
                'reviewer' => $f->reviewer?->name,
                'created_at' => $f->created_at?->toIso8601String(),
                'target' => $target,
            ];
        })->values()->all();

        return Inertia::render('Admin/Forum/Index', [
            'topics' => $topics,
            'flags' => $flags,
            'flag_status' => $flagStatus,
            'stats' => [
                'topics' => count($topics),
                'posts' => ForumPost::query()->whereNull('hidden_at')->count(),
                'hidden_posts' => ForumPost::query()->whereNotNull('hidden_at')->count(),
                'open_flags' => ForumFlag::query()->where('status', 'open')->count(),
            ],
            'forum_settings' => [
                'forum_enabled' => filter_var($settings->get('forum_enabled', true), FILTER_VALIDATE_BOOLEAN),
                'forum_allow_posts' => filter_var($settings->get('forum_allow_posts', true), FILTER_VALIDATE_BOOLEAN),
                'forum_allow_comments' => filter_var($settings->get('forum_allow_comments', true), FILTER_VALIDATE_BOOLEAN),
                'forum_allow_external_links' => filter_var($settings->get('forum_allow_external_links', true), FILTER_VALIDATE_BOOLEAN),
                'forum_auto_hide_flags_threshold' => (int) $settings->get('forum_auto_hide_flags_threshold', 3),
                'forum_blocked_keywords' => (string) $settings->get('forum_blocked_keywords', ''),
            ],
        ]);
    }

    public function storeTopic(Request $request): RedirectResponse
    {
        $slug = Str::slug((string) ($request->input('slug') ?: $request->input('name')));
        $request->merge(['slug' => $slug]);

        $validated = $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:80'],
            'slug' => ['required', 'string', 'max:80', 'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/', Rule::unique('forum_topics', 'slug')],
            'description' => ['nullable', 'string', 'max:280'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:999'],
        ]);

        $topic = ForumTopic::query()->create([
            'name' => trim($validated['name']),
            'slug' => $validated['slug'],
            'description' => trim((string) ($validated['description'] ?? '')) ?: null,
            'sort_order' => (int) ($validated['sort_order'] ?? 0),
        ]);

        $this->flushCache();
        AuditLog::record($request->user(), 'forum.topic.created', $topic, ['slug' => $topic->slug]);

        return back()->with('toast', ['id' => Str::random(8), 'message' => "Forum category \"{$topic->name}\" created.", 'variant' => 'success']);
    }

    public function updateTopic(Request $request, ForumTopic $topic): RedirectResponse
    {
        $slug = Str::slug((string) ($request->input('slug') ?: $request->input('name')));
        $request->merge(['slug' => $slug]);

        $validated = $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:80'],
            'slug' => ['required', 'string', 'max:80', 'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/', Rule::unique('forum_topics', 'slug')->ignore($topic->id)],
            'description' => ['nullable', 'string', 'max:280'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:999'],
        ]);

        $oldSlug = $topic->slug;
        DB::transaction(function () use ($topic, $validated, $oldSlug) {
            $topic->update([
                'name' => trim($validated['name']),
                'slug' => $validated['slug'],
                'description' => trim((string) ($validated['description'] ?? '')) ?: null,
                'sort_order' => (int) ($validated['sort_order'] ?? 0),
            ]);
            // Old topic links (and indexed URLs) 301 to the new one.
            if ($oldSlug !== $topic->slug) {
                Redirect::point('/forum/t/'.$oldSlug, '/forum/t/'.$topic->slug);
            }
        });

        $this->flushCache();
        AuditLog::record($request->user(), 'forum.topic.updated', $topic, ['slug' => $topic->slug]);

        return back()->with('toast', ['id' => Str::random(8), 'message' => "Forum category \"{$topic->name}\" updated.", 'variant' => 'success']);
    }

    public function destroyTopic(Request $request, ForumTopic $topic): RedirectResponse
    {
        if ($topic->posts()->exists()) {
            return back()->withErrors(['topic' => 'Cannot delete a category that still has posts. Move or delete its posts first.']);
        }

        $name = $topic->name;
        AuditLog::record($request->user(), 'forum.topic.deleted', $topic, ['slug' => $topic->slug]);
        $topic->delete();
        $this->flushCache();

        return back()->with('toast', ['id' => Str::random(8), 'message' => "Forum category \"{$name}\" deleted.", 'variant' => 'success']);
    }

    public function resolveFlag(Request $request, ForumFlag $flag): RedirectResponse
    {
        $validated = $request->validate([
            'action' => ['required', Rule::in(['hide', 'restore', 'delete', 'dismiss'])],
        ]);

        $action = $validated['action'];
        $model = $flag->flaggable_type === 'post'
            ? ForumPost::withTrashed()->find($flag->flaggable_id)
            : ForumComment::withTrashed()->find($flag->flaggable_id);

        if ($model !== null) {
            if ($action === 'hide') {
                $model->forceFill(['hidden_at' => now()])->save();
            } elseif ($action === 'restore') {
                if ($model->trashed()) {
                    $model->restore();
                }
                $model->forceFill(['hidden_at' => null])->save();
            } elseif ($action === 'delete') {
                $model->delete();
            }
        }

        $nextStatus = $action === 'dismiss' ? 'dismissed' : 'resolved';
        ForumFlag::query()
            ->where('flaggable_type', $flag->flaggable_type)
            ->where('flaggable_id', $flag->flaggable_id)
            ->where('status', 'open')
            ->update([
                'status' => $nextStatus,
                'reviewed_by' => $request->user()->id,
                'reviewed_at' => now(),
            ]);

        $this->flushCache();
        AuditLog::record($request->user(), 'forum.flag.'.$action, $flag);

        $msg = match ($action) {
            'hide' => 'Content marked as spam and hidden from the forum.',
            'restore' => 'Content restored and visible in the forum.',
            'delete' => 'Content deleted and flag resolved.',
            default => 'Flag dismissed.',
        };

        return back()->with('toast', ['id' => Str::random(8), 'message' => $msg, 'variant' => 'success']);
    }

    public function updateSettings(Request $request, Settings $settings): RedirectResponse
    {
        $validated = $request->validate([
            'forum_enabled' => ['required', 'boolean'],
            'forum_allow_posts' => ['required', 'boolean'],
            'forum_allow_comments' => ['required', 'boolean'],
            'forum_allow_external_links' => ['required', 'boolean'],
            'forum_auto_hide_flags_threshold' => ['required', 'integer', 'min:0', 'max:50'],
            'forum_blocked_keywords' => ['nullable', 'string', 'max:4000'],
        ]);

        foreach ($validated as $k => $v) {
            $settings->set($k, $v);
        }

        $this->flushCache();

        return back()->with('toast', ['id' => Str::random(8), 'message' => 'Forum settings and spam controls saved.', 'variant' => 'success']);
    }

    private function flushCache(): void
    {
        Cache::forget('forum:topics:v1');
        \App\Domain\Forum\Services\TrendingThreads::forget();
        foreach (['hot', 'new', 'top'] as $s) {
            Cache::forget('forum:feed:v2:all:'.$s);
        }
    }
}
