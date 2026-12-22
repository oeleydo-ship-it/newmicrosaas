<?php

namespace App\Http\Controllers;

use App\Domain\Admin\Services\Settings;
use App\Domain\Catalog\Enums\ProductStatus;
use App\Domain\Catalog\Models\Product;
use App\Domain\Forum\Actions\VoteForumComment;
use App\Domain\Forum\Actions\VoteForumPost;
use App\Domain\Forum\Models\ForumComment;
use App\Domain\Forum\Models\ForumCommentVote;
use App\Domain\Forum\Models\ForumFlag;
use App\Domain\Forum\Models\ForumPost;
use App\Domain\Forum\Models\ForumTopic;
use App\Domain\Forum\Models\ForumVote;
use App\Domain\Catalog\Services\FounderProducts;
use App\Domain\Forum\Support\ForumBody;
use App\Domain\Forum\Support\ForumSeo;
use App\Domain\Forum\Support\VideoEmbed;
use App\Domain\Extraction\Services\ImageOptimizer;
use App\Models\User;
use Illuminate\Support\Facades\Storage;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Reddit-style community forum: topics, Hot/New/Top posts, up/down voting,
 * nested threaded comments with up/down voting, and moderator pin/lock controls.
 */
class ForumController extends Controller
{
    /** Allowed values for ?comments= on a post page; the first is the default. */
    private const COMMENT_SORTS = ['best', 'new', 'old'];

    public function index(Request $request, ?string $topicSlug = null): Response
    {
        $this->ensureForumEnabled($request);

        $topics = $this->topicsWithCounts();

        $activeTopic = null;
        if ($topicSlug !== null) {
            foreach ($topics as $t) {
                if ($t['slug'] === $topicSlug) {
                    $activeTopic = [
                        'id' => $t['id'],
                        'name' => $t['name'],
                        'slug' => $t['slug'],
                        'description' => $t['description'],
                    ];
                    break;
                }
            }
            if ($activeTopic === null) {
                abort(404);
            }
        }

        $sort = in_array($request->string('sort')->toString(), ['hot', 'new', 'top'], true)
            ? $request->string('sort')->toString()
            : 'hot';

        $search = trim($request->string('q')->toString());
        $badge = trim($request->string('badge')->toString());
        if (! in_array($badge, \App\Domain\Catalog\Support\FounderBadges::keys(), true)) {
            $badge = '';
        }
        $pageNum = max(1, (int) $request->query('page', 1));

        $buildPosts = function () use ($activeTopic, $search, $sort, $badge) {
            $query = ForumPost::query()
                ->select([
                    'id',
                    'topic_id',
                    'user_id',
                    'product_id',
                    'title',
                    'slug',
                    // Enough of the rich-text body for a 220-char excerpt and its first inline image.
                    DB::raw('LEFT(body, 4000) as body'),
                    'link_url',
                    'image_url',
                    'video_url',
                    'status_badges',
                    'score',
                    'comments_count',
                    'is_pinned',
                    'is_locked',
                    'is_automated',
                    'created_at',
                ])
                ->whereNull('hidden_at')
                ->with([
                    'topic:id,name,slug',
                    'author:id,name',
                    'author.profile:id,user_id,username,display_name',
                    'product:id,name,slug',
                ])
                ->when($activeTopic !== null, fn ($q) => $q->where('topic_id', $activeTopic['id']))
                ->when($badge !== '', fn ($q) => $q->whereJsonContains('status_badges', $badge))
                ->when($search !== '', function ($q) use ($search) {
                    $like = '%'.str_replace(['%', '_'], ['\\%', '\\_'], $search).'%';
                    $q->where(function ($sub) use ($like) {
                        $sub->where('title', 'ilike', $like)->orWhere('body', 'ilike', $like);
                    });
                });

            $query->orderByDesc('is_pinned');

            match ($sort) {
                'new' => $query->orderByDesc('created_at'),
                'top' => $query->orderByDesc('score')->orderByDesc('created_at'),
                default => $query
                    ->orderByRaw('(score + 1) / POWER(GREATEST(EXTRACT(EPOCH FROM (NOW() - created_at)) / 3600.0, 0) + 2, 1.5) DESC')
                    ->orderByDesc('created_at'),
            };

            $paginated = $query->paginate(20)->withQueryString();

            return $paginated->through(fn (ForumPost $post) => [
                'id' => $post->id,
                'title' => $post->title,
                'slug' => $post->slug,
                'excerpt' => Str::limit(ForumBody::plainText((string) $post->body), 220),
                'link_url' => $post->link_url,
                'image_url' => $this->safeImage($post->image_url) ?? ForumBody::firstImage((string) $post->body),
                'video' => VideoEmbed::fromUrl($post->video_url),
                'status_badges' => array_values(array_filter((array) ($post->status_badges ?? []))),
                'score' => (int) $post->score,
                'comments_count' => (int) $post->comments_count,
                'is_pinned' => (bool) $post->is_pinned,
                'is_locked' => (bool) $post->is_locked,
                'is_automated' => (bool) $post->is_automated,
                'viewer_vote' => 0,
                'created_at' => $post->created_at?->toIso8601String(),
                'topic' => $post->topic ? [
                    'name' => $post->topic->name,
                    'slug' => $post->topic->slug,
                ] : null,
                'author' => $this->authorName($post->author),
                'author_username' => $post->author?->profile?->username,
                'product' => $post->product ? [
                    'name' => $post->product->name,
                    'slug' => $post->product->slug,
                ] : null,
            ])->toArray();
        };

        $cacheable = $search === '' && $badge === '' && $pageNum === 1;
        $cacheKey = 'forum:feed:v2:'.($activeTopic['slug'] ?? 'all').':'.$sort;
        $posts = $cacheable
            ? Cache::remember($cacheKey, 20, $buildPosts)
            : $buildPosts();

        if ($request->user() && ! empty($posts['data'])) {
            $postIds = array_column($posts['data'], 'id');
            $viewerVotes = ForumVote::query()
                ->where('user_id', $request->user()->id)
                ->whereIn('post_id', $postIds)
                ->pluck('value', 'post_id')
                ->map(fn ($v) => (int) $v)
                ->all();

            foreach ($posts['data'] as &$row) {
                $row['viewer_vote'] = $viewerVotes[$row['id']] ?? 0;
            }
            unset($row);
        }

        return Inertia::render('Forum/Index', [
            'topics' => $topics,
            'active_topic' => $activeTopic,
            'sort' => $sort,
            'q' => $search,
            'badge' => $badge,
            'founder_badges' => \App\Domain\Catalog\Support\FounderBadges::options(),
            'posts' => $posts,
            'seo' => ForumSeo::forFeed($activeTopic, $pageNum, (int) ($posts['total'] ?? 0), $badge !== ''),
        ]);
    }

    public function create(Request $request): Response
    {
        $this->ensureForumEnabled($request);
        $settings = app(Settings::class);
        if (! filter_var($settings->get('forum_allow_posts', true), FILTER_VALIDATE_BOOLEAN) && ! $request->user()->hasAnyRole(['admin', 'super_admin'])) {
            abort(403, 'New forum posts are currently paused by an administrator.');
        }

        $topics = ForumTopic::query()
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get(['id', 'name', 'slug', 'description'])
            ->all();

        $products = Product::query()
            ->where('status', ProductStatus::Published->value)
            ->orderBy('name')
            ->limit(150)
            ->get(['id', 'name', 'slug'])
            ->all();

        return Inertia::render('Forum/Create', [
            'topics' => $topics,
            'products' => $products,
            'founder_badges' => \App\Domain\Catalog\Support\FounderBadges::options(),
            'default_topic' => $request->string('topic')->toString() ?: null,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->ensureForumEnabled($request);
        $settings = app(Settings::class);
        $isAdmin = $request->user()->hasAnyRole(['admin', 'super_admin']);
        if (! $isAdmin && ! filter_var($settings->get('forum_allow_posts', true), FILTER_VALIDATE_BOOLEAN)) {
            abort(403, 'New forum posts are currently paused by an administrator.');
        }

        $validated = $request->validate([
            'topic_id' => ['required', 'integer', 'exists:forum_topics,id'],
            'title' => ['required', 'string', 'min:4', 'max:180'],
            'body' => $this->richBodyRules(10, 10000),
            'link_url' => ['nullable', 'url:http,https', 'max:255'],
            ...$this->mediaRules(),
            'status_badges' => ['sometimes', 'array', 'max:4'],
            'status_badges.*' => ['string', Rule::in(\App\Domain\Catalog\Support\FounderBadges::keys())],
            'product_id' => [
                'nullable',
                'integer',
                Rule::exists('products', 'id')->where('status', ProductStatus::Published->value),
            ],
        ]);
        $validated['body'] = ForumBody::sanitize($validated['body']);

        if (! $isAdmin && ! empty($validated['link_url']) && ! filter_var($settings->get('forum_allow_external_links', true), FILTER_VALIDATE_BOOLEAN)) {
            return back()->withErrors(['link_url' => 'External links in forum posts are disabled by the administrator.'])->withInput();
        }

        if (! $isAdmin && ($blocked = $this->findBlockedKeyword($validated['title'].' '.ForumBody::plainText($validated['body']).' '.$validated['body'].' '.($validated['video_url'] ?? ''), $settings)) !== null) {
            return back()->withErrors(['body' => 'Your post triggered the community spam filter. Please revise and try again.'])->withInput();
        }

        $baseSlug = Str::slug($validated['title']) ?: 'post';
        $slug = Str::limit($baseSlug, 180, '').'-'.Str::lower(Str::random(6));

        $post = DB::transaction(function () use ($request, $validated, $slug) {
            $post = ForumPost::create([
                'topic_id' => (int) $validated['topic_id'],
                'user_id' => $request->user()->id,
                'product_id' => $validated['product_id'] ?? null,
                'title' => trim($validated['title']),
                'slug' => $slug,
                'body' => $validated['body'],
                'link_url' => ! empty($validated['link_url']) ? trim($validated['link_url']) : null,
                'image_url' => $validated['image_url'] ?? null,
                'video_url' => ! empty($validated['video_url']) ? trim($validated['video_url']) : null,
                'status_badges' => \App\Domain\Catalog\Support\FounderBadges::normalize((array) ($validated['status_badges'] ?? [])),
                'score' => 1,
            ]);

            // Auto-upvote own post like Reddit.
            ForumVote::create([
                'post_id' => $post->id,
                'user_id' => $request->user()->id,
                'value' => 1,
            ]);

            return $post;
        });

        $this->flushForumCache($post->topic?->slug);

        return redirect()->route('forum.show', $post->slug)
            ->with('toast', ['id' => uniqid('t', true), 'message' => 'Post published to the community forum.', 'variant' => 'success']);
    }

    /**
     * Topics with visible post counts, cached briefly. Shared by the feed and post pages.
     *
     * @return array<int, array{id:int,name:string,slug:string,description:?string,posts_count:int}>
     */
    private function topicsWithCounts(): array
    {
        return Cache::remember('forum:topics:v1', 60, function () {
            return ForumTopic::query()
                ->withCount(['posts' => fn ($q) => $q->whereNull('hidden_at')])
                ->orderBy('sort_order')
                ->orderBy('name')
                ->get(['id', 'name', 'slug', 'description'])
                ->map(fn (ForumTopic $t) => [
                    'id' => $t->id,
                    'name' => $t->name,
                    'slug' => $t->slug,
                    'description' => $t->description,
                    'posts_count' => (int) $t->posts_count,
                ])
                ->values()
                ->all();
        });
    }

    public function show(Request $request, string $slug): Response
    {
        $post = ForumPost::query()
            ->where('slug', $slug)
            ->whereNull('hidden_at')
            ->with([
                'topic:id,name,slug',
                'author:id,name',
                'author.profile:id,user_id,username,display_name',
                'product:id,name,slug',
                'product.categories:id,name,slug',
            ])
            ->firstOrFail();

        $viewer = $request->user();
        $isModerator = (bool) $viewer?->hasAnyRole(['moderator', 'admin', 'super_admin']);

        $viewerPostVote = $viewer
            ? (int) (ForumVote::query()->where('post_id', $post->id)->where('user_id', $viewer->id)->value('value') ?? 0)
            : 0;

        // Comment order applies at every level of the thread, since the tree is built from this list.
        $commentSort = $request->query('comments');
        $commentSort = is_string($commentSort) && in_array($commentSort, self::COMMENT_SORTS, true) ? $commentSort : 'best';

        $commentsQuery = ForumComment::query()
            ->where('post_id', $post->id)
            ->whereNull('hidden_at')
            ->with(['author:id,name', 'author.profile:id,user_id,username,display_name']);

        match ($commentSort) {
            'new' => $commentsQuery->orderByDesc('created_at')->orderByDesc('id'),
            'old' => $commentsQuery->orderBy('created_at')->orderBy('id'),
            default => $commentsQuery->orderByDesc('score')->orderBy('created_at')->orderBy('id'),
        };

        $allComments = $commentsQuery->get();

        $commentVotes = [];
        if ($viewer && $allComments->isNotEmpty()) {
            $commentVotes = ForumCommentVote::query()
                ->where('user_id', $viewer->id)
                ->whereIn('comment_id', $allComments->pluck('id'))
                ->pluck('value', 'comment_id')
                ->map(fn ($v) => (int) $v)
                ->all();
        }

        // Build nested tree keyed by parent_id.
        $byParent = [];
        foreach ($allComments as $comment) {
            $key = $comment->parent_id ?? 0;
            $byParent[$key][] = $comment;
        }

        $buildTree = function (int $parentId, int $depth = 0) use (&$buildTree, $byParent, $commentVotes, $viewer, $isModerator): array {
            $nodes = [];
            foreach ($byParent[$parentId] ?? [] as $c) {
                $nodes[] = [
                    'id' => $c->id,
                    'parent_id' => $c->parent_id,
                    'body_html' => ForumBody::toHtml((string) $c->body),
                    'score' => (int) $c->score,
                    'viewer_vote' => $commentVotes[$c->id] ?? 0,
                    'author' => $this->authorName($c->author),
                    'author_username' => $c->author?->profile?->username,
                    'created_at' => $c->created_at?->toIso8601String(),
                    'can_delete' => $viewer !== null && ($isModerator || $c->user_id === $viewer->id),
                    'replies' => $depth < 6 ? $buildTree($c->id, $depth + 1) : [],
                ];
            }

            return $nodes;
        };

        $viewerFlagged = $viewer !== null && ForumFlag::query()
            ->where('flaggable_type', 'post')
            ->where('flaggable_id', $post->id)
            ->where('user_id', $viewer->id)
            ->exists();

        $image = $this->safeImage($post->image_url) ?? ForumBody::firstImage((string) $post->body);

        return Inertia::render('Forum/Show', [
            'seo' => ForumSeo::forThread($post, $allComments, $image),
            'related' => $this->relatedLinks($post),
            'post' => [
                'id' => $post->id,
                'title' => $post->title,
                'slug' => $post->slug,
                'body_html' => ForumBody::toHtml((string) $post->body),
                'link_url' => $post->link_url,
                'image_url' => $this->safeImage($post->image_url),
                'video' => VideoEmbed::fromUrl($post->video_url),
                'score' => (int) $post->score,
                'comments_count' => (int) $post->comments_count,
                'is_pinned' => (bool) $post->is_pinned,
                'is_locked' => (bool) $post->is_locked,
                'is_automated' => (bool) $post->is_automated,
                'viewer_vote' => $viewerPostVote,
                'viewer_flagged' => $viewerFlagged,
                'created_at' => $post->created_at?->toIso8601String(),
                'topic' => $post->topic ? ['name' => $post->topic->name, 'slug' => $post->topic->slug] : null,
                'author' => $this->authorName($post->author),
                'author_username' => $post->author?->profile?->username,
                'product' => $post->product ? ['name' => $post->product->name, 'slug' => $post->product->slug] : null,
                'can_edit' => $viewer !== null && ($isModerator || $post->user_id === $viewer->id),
                'can_delete' => $viewer !== null && ($isModerator || $post->user_id === $viewer->id),
                'can_moderate' => $isModerator,
            ],
            'comments' => $buildTree(0),
            'comment_sort' => $commentSort,
            'topics' => $this->topicsWithCounts(),
            'allow_comments' => filter_var(app(Settings::class)->get('forum_allow_comments', true), FILTER_VALIDATE_BOOLEAN),
            'flag_reasons' => ForumFlag::REASONS,
        ]);
    }

    public function edit(Request $request, string $slug): Response
    {
        $post = ForumPost::query()->where('slug', $slug)->whereNull('hidden_at')->firstOrFail();
        $user = $request->user();
        abort_unless($user->hasAnyRole(['moderator', 'admin', 'super_admin']) || $post->user_id === $user->id, 403);

        $topics = ForumTopic::query()->orderBy('sort_order')->orderBy('name')->get(['id', 'name', 'slug', 'description'])->all();

        return Inertia::render('Forum/Edit', [
            'post' => [
                'id' => $post->id,
                'slug' => $post->slug,
                'topic_id' => $post->topic_id,
                'title' => $post->title,
                'body' => $post->body,
                'link_url' => $post->link_url ?? '',
                'image_url' => $this->safeImage($post->image_url) ?? '',
                'video_url' => $post->video_url ?? '',
                'status_badges' => array_values(array_filter((array) ($post->status_badges ?? []))),
            ],
            'topics' => $topics,
        ]);
    }

    public function update(Request $request, string $slug): RedirectResponse
    {
        $post = ForumPost::query()->where('slug', $slug)->whereNull('hidden_at')->firstOrFail();
        $user = $request->user();
        $isAdmin = $user->hasAnyRole(['admin', 'super_admin']);
        abort_unless($user->hasAnyRole(['moderator', 'admin', 'super_admin']) || $post->user_id === $user->id, 403);

        $validated = $request->validate([
            'topic_id' => ['required', 'integer', 'exists:forum_topics,id'],
            'title' => ['required', 'string', 'min:4', 'max:180'],
            'body' => $this->richBodyRules(10, 10000),
            'link_url' => ['nullable', 'url:http,https', 'max:255'],
            ...$this->mediaRules(),
            'status_badges' => ['sometimes', 'array', 'max:4'],
            'status_badges.*' => ['string', Rule::in(\App\Domain\Catalog\Support\FounderBadges::keys())],
        ]);
        $validated['body'] = ForumBody::sanitize($validated['body']);

        $settings = app(Settings::class);
        if (! $isAdmin && ($this->findBlockedKeyword($validated['title'].' '.ForumBody::plainText($validated['body']).' '.$validated['body'].' '.($validated['video_url'] ?? ''), $settings) !== null)) {
            return back()->withErrors(['body' => 'Your edit triggered the community spam filter.'])->withInput();
        }

        $changes = [
            'topic_id' => (int) $validated['topic_id'],
            'title' => trim($validated['title']),
            'body' => $validated['body'],
            'link_url' => ! empty($validated['link_url']) ? trim($validated['link_url']) : null,
            'status_badges' => \App\Domain\Catalog\Support\FounderBadges::normalize((array) ($validated['status_badges'] ?? [])),
        ];
        // Only touch media when the form sent the fields, so older clients don't wipe them.
        if ($request->exists('image_url')) {
            $changes['image_url'] = $validated['image_url'] ?? null;
        }
        if ($request->exists('video_url')) {
            $changes['video_url'] = ! empty($validated['video_url']) ? trim($validated['video_url']) : null;
        }
        $post->update($changes);

        $this->flushForumCache($post->topic?->slug);

        return redirect()->route('forum.show', $post->slug)
            ->with('toast', ['id' => Str::random(8), 'message' => 'Forum post updated.', 'variant' => 'success']);
    }

    public function flagPost(Request $request, string $slug): RedirectResponse
    {
        $post = ForumPost::query()->where('slug', $slug)->whereNull('hidden_at')->firstOrFail();
        $validated = $request->validate([
            'reason' => ['required', 'string', Rule::in(array_keys(ForumFlag::REASONS))],
            'details' => ['nullable', 'string', 'max:500'],
        ]);

        ForumFlag::query()->updateOrCreate(
            ['flaggable_type' => 'post', 'flaggable_id' => $post->id, 'user_id' => $request->user()->id],
            ['reason' => $validated['reason'], 'details' => trim((string) ($validated['details'] ?? '')) ?: null, 'status' => 'open']
        );

        $threshold = (int) app(Settings::class)->get('forum_auto_hide_flags_threshold', 3);
        if ($threshold > 0) {
            $openCount = ForumFlag::query()
                ->where('flaggable_type', 'post')
                ->where('flaggable_id', $post->id)
                ->where('status', 'open')
                ->count();
            if ($openCount >= $threshold) {
                $post->forceFill(['hidden_at' => now()])->save();
                $this->flushForumCache($post->topic?->slug);

                return redirect()->route('forum.index')
                    ->with('toast', ['id' => Str::random(8), 'message' => 'Post flagged as spam and automatically hidden pending moderator review.', 'variant' => 'success']);
            }
        }

        return back()->with('toast', ['id' => Str::random(8), 'message' => 'Report submitted. Moderators will review this post.', 'variant' => 'success']);
    }

    public function flagComment(Request $request, ForumComment $comment): RedirectResponse
    {
        abort_if($comment->hidden_at !== null, 404);
        $validated = $request->validate([
            'reason' => ['required', 'string', Rule::in(array_keys(ForumFlag::REASONS))],
            'details' => ['nullable', 'string', 'max:500'],
        ]);

        ForumFlag::query()->updateOrCreate(
            ['flaggable_type' => 'comment', 'flaggable_id' => $comment->id, 'user_id' => $request->user()->id],
            ['reason' => $validated['reason'], 'details' => trim((string) ($validated['details'] ?? '')) ?: null, 'status' => 'open']
        );

        $threshold = (int) app(Settings::class)->get('forum_auto_hide_flags_threshold', 3);
        if ($threshold > 0) {
            $openCount = ForumFlag::query()
                ->where('flaggable_type', 'comment')
                ->where('flaggable_id', $comment->id)
                ->where('status', 'open')
                ->count();
            if ($openCount >= $threshold) {
                $comment->forceFill(['hidden_at' => now()])->save();
            }
        }

        return back()->with('toast', ['id' => Str::random(8), 'message' => 'Comment reported to moderators.', 'variant' => 'success']);
    }

    public function votePost(Request $request, string $slug, VoteForumPost $voteAction): JsonResponse
    {
        $post = ForumPost::query()->where('slug', $slug)->whereNull('hidden_at')->firstOrFail();

        $validated = $request->validate([
            'value' => ['required', 'integer', Rule::in([-1, 0, 1])],
        ]);

        $result = $voteAction->handle($request->user(), $post, (int) $validated['value']);

        return response()->json($result);
    }

    public function storeComment(Request $request, string $slug): RedirectResponse
    {
        $this->ensureForumEnabled($request);
        $settings = app(Settings::class);
        $isAdmin = $request->user()->hasAnyRole(['admin', 'super_admin']);
        if (! $isAdmin && ! filter_var($settings->get('forum_allow_comments', true), FILTER_VALIDATE_BOOLEAN)) {
            abort(403, 'Forum comments are currently paused by an administrator.');
        }

        $post = ForumPost::query()->where('slug', $slug)->whereNull('hidden_at')->firstOrFail();

        if ($post->is_locked && ! $request->user()->hasAnyRole(['moderator', 'admin', 'super_admin'])) {
            abort(403, 'This discussion is locked.');
        }

        $validated = $request->validate([
            'body' => $this->richBodyRules(2, 4000),
            'parent_id' => ['nullable', 'integer'],
        ]);
        $validated['body'] = ForumBody::sanitize($validated['body']);

        if (! $isAdmin && $this->findBlockedKeyword(ForumBody::plainText($validated['body']).' '.$validated['body'], $settings) !== null) {
            return back()->withErrors(['body' => 'Your comment triggered the community spam filter.'])->withInput();
        }

        $parentId = null;
        if (! empty($validated['parent_id'])) {
            $parent = ForumComment::query()
                ->where('id', (int) $validated['parent_id'])
                ->where('post_id', $post->id)
                ->whereNull('hidden_at')
                ->first();

            if ($parent === null) {
                return back()->withErrors(['parent_id' => 'Parent comment not found on this post.']);
            }
            $parentId = $parent->id;
        }

        DB::transaction(function () use ($request, $post, $validated, $parentId) {
            $comment = ForumComment::create([
                'post_id' => $post->id,
                'user_id' => $request->user()->id,
                'parent_id' => $parentId,
                'body' => $validated['body'],
                'score' => 1,
            ]);

            ForumCommentVote::create([
                'comment_id' => $comment->id,
                'user_id' => $request->user()->id,
                'value' => 1,
            ]);

            $post->increment('comments_count', 1, ['content_updated_at' => now()]); // a reply is new text on the page
        });

        return back()->with('toast', ['id' => uniqid('t', true), 'message' => 'Comment posted.', 'variant' => 'success']);
    }

    public function voteComment(Request $request, ForumComment $comment, VoteForumComment $voteAction): JsonResponse
    {
        abort_if($comment->hidden_at !== null, 404);

        $validated = $request->validate([
            'value' => ['required', 'integer', Rule::in([-1, 0, 1])],
        ]);

        $result = $voteAction->handle($request->user(), $comment, (int) $validated['value']);

        return response()->json($result);
    }

    public function destroyPost(Request $request, string $slug): RedirectResponse
    {
        $post = ForumPost::query()->where('slug', $slug)->firstOrFail();
        $user = $request->user();
        $isMod = $user->hasAnyRole(['moderator', 'admin', 'super_admin']);

        abort_unless($isMod || $post->user_id === $user->id, 403);

        $topicSlug = $post->topic?->slug;
        $post->delete();
        $this->flushForumCache($topicSlug);

        return redirect()->route('forum.index')
            ->with('toast', ['id' => uniqid('t', true), 'message' => 'Post removed.', 'variant' => 'success']);
    }

    public function destroyComment(Request $request, ForumComment $comment): RedirectResponse
    {
        $user = $request->user();
        $isMod = $user->hasAnyRole(['moderator', 'admin', 'super_admin']);

        abort_unless($isMod || $comment->user_id === $user->id, 403);

        DB::transaction(function () use ($comment) {
            $postId = $comment->post_id;
            $comment->delete();
            ForumPost::query()->whereKey($postId)->where('comments_count', '>', 0)->decrement('comments_count');
        });

        return back()->with('toast', ['id' => uniqid('t', true), 'message' => 'Comment deleted.', 'variant' => 'success']);
    }

    public function togglePin(Request $request, string $slug): RedirectResponse
    {
        abort_unless($request->user()->hasAnyRole(['moderator', 'admin', 'super_admin']), 403);

        $post = ForumPost::query()->where('slug', $slug)->firstOrFail();
        $post->update(['is_pinned' => ! $post->is_pinned]);

        return back()->with('toast', [
            'id' => uniqid('t', true),
            'message' => $post->is_pinned ? 'Post pinned.' : 'Post unpinned.',
            'variant' => 'success',
        ]);
    }

    public function toggleLock(Request $request, string $slug): RedirectResponse
    {
        abort_unless($request->user()->hasAnyRole(['moderator', 'admin', 'super_admin']), 403);

        $post = ForumPost::query()->where('slug', $slug)->firstOrFail();
        $post->update(['is_locked' => ! $post->is_locked]);

        return back()->with('toast', [
            'id' => uniqid('t', true),
            'message' => $post->is_locked ? 'Post locked.' : 'Post unlocked.',
            'variant' => 'success',
        ]);
    }

    private function ensureForumEnabled(Request $request): void
    {
        $enabled = filter_var(app(Settings::class)->get('forum_enabled', true), FILTER_VALIDATE_BOOLEAN);
        if (! $enabled && ! $request->user()?->hasAnyRole(['admin', 'super_admin'])) {
            abort(404, 'The community forum is currently disabled.');
        }
    }

    private function findBlockedKeyword(string $text, Settings $settings): ?string
    {
        $raw = (string) $settings->get('forum_blocked_keywords', '');
        $keywords = array_filter(array_map('trim', preg_split('/[\r\n,]+/', $raw) ?: []));
        $haystack = mb_strtolower($text);

        foreach ($keywords as $kw) {
            if ($kw !== '' && str_contains($haystack, mb_strtolower($kw))) {
                return $kw;
            }
        }

        return null;
    }

    private function flushForumCache(?string $topicSlug = null): void
    {
        Cache::forget('forum:topics:v1');
        \App\Domain\Forum\Services\TrendingThreads::forget();
        foreach (['hot', 'new', 'top'] as $s) {
            Cache::forget('forum:feed:v2:all:'.$s);
            if ($topicSlug) {
                Cache::forget('forum:feed:v2:'.$topicSlug.':'.$s);
            }
        }
    }

    /**
     * Rules for a rich-text body: the raw HTML is capped generously, while the length
     * limits apply to the readable text so markup doesn't count against the writer.
     * When admins switch off external links, links inside the text are refused too.
     *
     * @return array<int, mixed>
     */
    private function richBodyRules(int $minChars, int $maxChars): array
    {
        return [
            'required',
            'string',
            'max:'.($maxChars * 6),
            function (string $attribute, mixed $value, \Closure $fail) use ($minChars, $maxChars): void {
                $clean = ForumBody::sanitize((string) $value);
                $length = mb_strlen(ForumBody::plainText($clean));
                if ($length < $minChars) {
                    $fail("Please write at least {$minChars} characters.");
                } elseif ($length > $maxChars) {
                    $fail("Please keep it under {$maxChars} characters.");
                }

                $user = request()->user();
                $linksAllowed = filter_var(app(Settings::class)->get('forum_allow_external_links', true), FILTER_VALIDATE_BOOLEAN)
                    || ($user && $user->hasAnyRole(['admin', 'super_admin']));
                if (! $linksAllowed && ForumBody::hasExternalLinks($clean)) {
                    $fail('External links in forum posts are disabled by the administrator.');
                }
            },
        ];
    }

    /** @return array<string, array<int, mixed>> */
    private function mediaRules(): array
    {
        return [
            'image_url' => ['nullable', 'string', 'max:255', 'regex:'.ForumBody::UPLOAD_PATTERN],
            'video_url' => [
                'nullable',
                'string',
                'max:500',
                function (string $attribute, mixed $value, \Closure $fail): void {
                    if (is_string($value) && trim($value) !== '' && VideoEmbed::fromUrl($value) === null) {
                        $fail('Paste a YouTube, Vimeo or Loom video link.');
                    }
                },
            ],
        ];
    }

    private function safeImage(?string $url): ?string
    {
        return ForumBody::isUploadedImage($url) ? $url : null;
    }

    /**
     * Image upload for forum posts (cover image and images inside the text).
     * Raster only, re-encoded to WebP and scaled to at most 1200px, which also strips
     * EXIF data such as GPS location from phone photos.
     */
    public function uploadImage(Request $request, ImageOptimizer $optimizer): JsonResponse
    {
        $this->ensureForumEnabled($request);

        $request->validate([
            'file' => ['required', 'file', 'image', 'mimes:png,jpg,jpeg,webp,gif', 'max:8192'],
        ]);

        $bytes = (string) $request->file('file')->get();
        if ($bytes === '') {
            return response()->json(['message' => 'Could not read the uploaded image.'], 422);
        }

        try {
            $optimized = $optimizer->optimize($bytes, 'og-image');
        } catch (\Throwable) {
            return response()->json(['message' => 'This image could not be processed. Try a PNG, JPEG, WebP or GIF.'], 422);
        }

        $ext = match ($optimized->mime) {
            'image/png' => 'png',
            'image/jpeg' => 'jpg',
            'image/gif' => 'gif',
            default => 'webp',
        };
        $filename = 'img-'.bin2hex(random_bytes(8)).'.'.$ext;
        Storage::disk((string) config('screenshots.disk', 'local'))->put("forum/{$filename}", $optimized->bytes);

        return response()->json(['url' => "/media/forum/{$filename}"]);
    }

    /**
     * "Related topics & hubs" for a thread: other threads in its topic, the topic and product hubs, and the
     * author's published products. Two small queries, each eager-loaded; nothing per row.
     *
     * @return array<string, mixed>
     */
    private function relatedLinks(ForumPost $post): array
    {
        $threads = $post->topic_id === null ? [] : ForumPost::query()
            ->where('topic_id', $post->topic_id)
            ->whereKeyNot($post->id)
            ->whereNull('hidden_at')
            ->orderByDesc('is_pinned')
            ->orderByRaw('(GREATEST(score, 0) + 2 * comments_count + 1) / POWER(GREATEST(EXTRACT(EPOCH FROM (NOW() - GREATEST(created_at, updated_at))) / 3600.0, 0) + 2, 1.2) DESC')
            ->limit(4)
            ->get(['id', 'title', 'slug', 'score', 'comments_count'])
            ->map(fn (ForumPost $p) => [
                'title' => $p->title,
                'href' => '/forum/'.$p->slug,
                'score' => (int) $p->score,
                'comments_count' => (int) $p->comments_count,
            ])->all();

        $hubs = [];
        if ($post->topic) {
            $hubs[] = ['label' => "All {$post->topic->name} discussions", 'href' => '/forum/t/'.$post->topic->slug];
        }
        $hubs[] = ['label' => 'Community forum', 'href' => '/forum'];
        if ($post->product) {
            $hubs[] = ['label' => $post->product->name, 'href' => '/products/'.$post->product->slug];
            if ($category = $post->product->categories->first()) {
                $hubs[] = ['label' => "Best {$category->name} software", 'href' => '/categories/'.$category->slug];
            }
        }

        return [
            'threads' => $threads,
            'hubs' => $hubs,
            'author' => [
                'name' => $this->authorName($post->author),
                'username' => $post->author?->profile?->username,
                'products' => $post->user_id ? FounderProducts::forUsers([$post->user_id], 3)[$post->user_id] ?? [] : [],
            ],
        ];
    }

    private function authorName(?User $user): string
    {
        if (! $user) {
            return 'Deleted user';
        }

        return $user->profile?->display_name ?: $user->name;
    }
}
