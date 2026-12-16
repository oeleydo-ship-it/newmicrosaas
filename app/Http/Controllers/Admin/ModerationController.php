<?php

namespace App\Http\Controllers\Admin;

use App\Domain\Community\Models\ReviewReport;
use App\Domain\Forum\Models\ForumPost;
use App\Domain\Launch\Enums\LaunchStatus;
use App\Domain\Launch\Models\Launch;
use App\Domain\Submission\Enums\SubmissionStatus;
use App\Domain\Submission\Models\Submission;
use App\Http\Controllers\Controller;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Unified Moderation Hub (/moderation) accessible to moderators, admins, and super_admins.
 */
class ModerationController extends Controller
{
    public function __invoke(): Response
    {
        $pendingSubmissions = Submission::query()
            ->where('status', SubmissionStatus::Submitted->value)
            ->with('user:id,name,email')
            ->latest('id')
            ->limit(15)
            ->get()
            ->map(fn (Submission $s) => [
                'id' => $s->id,
                'domain' => $s->domain,
                'submitted_url' => $s->submitted_url,
                'submitter' => $s->user?->name ?? 'Unknown',
                'created_at' => $s->created_at?->toIso8601String(),
                'review_url' => route('admin.submissions.show', $s, false),
            ])
            ->values()
            ->all();

        $openReports = ReviewReport::query()
            ->whereNull('resolved_at')
            ->with(['review.product:id,name,slug', 'review.author:id,name', 'reporter:id,name'])
            ->latest('id')
            ->limit(15)
            ->get()
            ->filter(fn (ReviewReport $r) => $r->review !== null)
            ->map(fn (ReviewReport $r) => [
                'id' => $r->id,
                'review_id' => $r->review_id,
                'reason' => $r->reason,
                'product_name' => $r->review->product?->name ?? 'Product',
                'review_body' => Str::limit((string) $r->review->body, 180),
                'review_hidden' => $r->review->hidden_at !== null,
                'reporter' => $r->reporter?->name ?? 'Member',
                'created_at' => $r->created_at?->toIso8601String(),
            ])
            ->values()
            ->all();

        $pendingLaunches = Launch::query()
            ->where('status', LaunchStatus::PendingApproval->value)
            ->with(['product:id,name,slug', 'submitter:id,name'])
            ->latest('id')
            ->limit(15)
            ->get()
            ->map(fn (Launch $l) => [
                'id' => $l->id,
                'title' => $l->title ?: ($l->product?->name ?? 'Launch'),
                'product_name' => $l->product?->name ?? 'Product',
                'submitter' => $l->submitter?->name ?? 'Maker',
                'launch_date' => $l->launch_date?->toDateString(),
            ])
            ->values()
            ->all();

        $recentForumPosts = ForumPost::query()
            ->whereNull('hidden_at')
            ->with(['topic:id,name,slug', 'author:id,name'])
            ->latest('id')
            ->limit(10)
            ->get()
            ->map(fn (ForumPost $p) => [
                'id' => $p->id,
                'title' => $p->title,
                'slug' => $p->slug,
                'topic' => $p->topic?->slug ?? 'general',
                'author' => $p->author?->name ?? 'Member',
                'score' => (int) $p->score,
                'comments_count' => (int) $p->comments_count,
                'is_pinned' => (bool) $p->is_pinned,
                'is_locked' => (bool) $p->is_locked,
                'created_at' => $p->created_at?->toIso8601String(),
            ])
            ->values()
            ->all();

        return Inertia::render('Moderation/Index', [
            'counts' => [
                'pending_submissions' => Submission::query()->where('status', SubmissionStatus::Submitted->value)->count(),
                'open_reports' => ReviewReport::query()->whereNull('resolved_at')->count(),
                'pending_launches' => Launch::query()->where('status', LaunchStatus::PendingApproval->value)->count(),
                'forum_posts' => ForumPost::query()->whereNull('hidden_at')->count(),
            ],
            'pending_submissions' => $pendingSubmissions,
            'open_reports' => $openReports,
            'pending_launches' => $pendingLaunches,
            'recent_forum_posts' => $recentForumPosts,
        ]);
    }
}
