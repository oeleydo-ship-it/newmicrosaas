<?php

namespace App\Http\Controllers;

use App\Domain\Catalog\Enums\ProductStatus;
use App\Domain\Launch\Models\Launch;
use App\Domain\Launch\Models\LaunchComment;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** Launch discussion comments: post, reply, like/unlike, report, and delete. */
class LaunchCommentController extends Controller
{
    public const REPORT_REASONS = ['spam', 'abusive', 'off_topic', 'other'];

    public function store(Request $request, string $slug): RedirectResponse|JsonResponse
    {
        $launch = Launch::query()
            ->where('slug', $slug)
            ->publiclyVisible()
            ->whereHas('product', fn ($q) => $q->where('status', ProductStatus::Published->value))
            ->firstOrFail();

        $validated = $request->validate([
            'body' => ['required', 'string', 'min:2', 'max:2000'],
            'parent_id' => ['nullable', 'integer'],
        ]);

        $parentId = null;
        if (! empty($validated['parent_id'])) {
            $parent = LaunchComment::query()
                ->where('id', (int) $validated['parent_id'])
                ->where('launch_id', $launch->id)
                ->whereNull('hidden_at')
                ->first();

            if ($parent === null) {
                return $request->expectsJson()
                    ? response()->json(['errors' => ['parent_id' => ['The parent comment does not exist on this launch.']]], 422)
                    : back()->withErrors(['parent_id' => 'The parent comment does not exist on this launch.']);
            }
            // Keep threads 1 level deep by attaching replies-to-replies to the top-level parent.
            $parentId = $parent->parent_id ?? $parent->id;
        }

        $comment = DB::transaction(function () use ($launch, $request, $validated, $parentId) {
            $created = LaunchComment::query()->create([
                'launch_id' => $launch->id,
                'user_id' => $request->user()->id,
                'parent_id' => $parentId,
                'body' => trim($validated['body']),
            ]);

            DB::table('launches')->where('id', $launch->id)->increment('comments_count');

            return $created;
        });

        if ($request->expectsJson()) {
            return response()->json(['id' => $comment->id, 'parent_id' => $comment->parent_id], 201);
        }

        return back()->with('toast', ['id' => uniqid('t', true), 'message' => 'Comment posted.', 'variant' => 'success']);
    }

    public function destroy(Request $request, LaunchComment $comment): RedirectResponse|JsonResponse
    {
        $user = $request->user();
        $isMod = $user->hasAnyRole(['moderator', 'admin', 'super_admin']);
        if ($comment->user_id !== $user->id && ! $isMod) {
            abort(403);
        }

        DB::transaction(function () use ($comment) {
            $deleted = $comment->delete();
            if ($deleted) {
                DB::statement(
                    'update launches set comments_count = greatest(comments_count - 1, 0) where id = ?',
                    [$comment->launch_id],
                );
            }
        });

        if ($request->expectsJson()) {
            return response()->json(['deleted' => true]);
        }

        return back()->with('toast', ['id' => uniqid('t', true), 'message' => 'Comment deleted.', 'variant' => 'success']);
    }

    public function like(Request $request, LaunchComment $comment): JsonResponse
    {
        return $this->setLike($request, $comment, true);
    }

    public function unlike(Request $request, LaunchComment $comment): JsonResponse
    {
        return $this->setLike($request, $comment, false);
    }

    private function setLike(Request $request, LaunchComment $comment, bool $liked): JsonResponse
    {
        if ($comment->hidden_at !== null) {
            abort(404);
        }

        $result = DB::transaction(function () use ($request, $comment, $liked) {
            if ($liked) {
                $changed = DB::affectingStatement(
                    'insert into launch_comment_likes (user_id, comment_id, created_at) values (?, ?, ?) on conflict (user_id, comment_id) do nothing',
                    [$request->user()->id, $comment->id, now()],
                ) === 1;
                $delta = '+ 1';
            } else {
                $changed = DB::table('launch_comment_likes')
                    ->where('user_id', $request->user()->id)
                    ->where('comment_id', $comment->id)
                    ->delete() === 1;
                $delta = '- 1';
            }

            if ($changed) {
                $count = (int) DB::scalar(
                    "update launch_comments set likes_count = greatest(likes_count {$delta}, 0) where id = ? returning likes_count",
                    [$comment->id],
                );
            } else {
                $count = (int) DB::table('launch_comments')->where('id', $comment->id)->value('likes_count');
            }

            return ['liked' => $liked, 'count' => $count];
        });

        return response()->json($result);
    }

    public function report(Request $request, LaunchComment $comment): RedirectResponse|JsonResponse
    {
        if ($comment->hidden_at !== null) {
            abort(404);
        }
        if ($comment->user_id === $request->user()->id) {
            abort(403, 'You cannot report your own comment.');
        }

        $validated = $request->validate([
            'reason' => ['required', 'string', Rule::in(self::REPORT_REASONS)],
            'details' => ['nullable', 'string', 'max:1000'],
        ]);

        $inserted = DB::affectingStatement(
            'insert into launch_comment_reports (user_id, comment_id, reason, details, created_at, updated_at) values (?, ?, ?, ?, ?, ?) on conflict (user_id, comment_id) do nothing',
            [$request->user()->id, $comment->id, $validated['reason'], $validated['details'] ?? null, now(), now()],
        ) === 1;

        if (! $inserted) {
            return $request->expectsJson()
                ? response()->json(['message' => 'You have already reported this comment.'], 422)
                : back()->withErrors(['report' => 'You have already reported this comment.']);
        }

        if ($request->expectsJson()) {
            return response()->json(['reported' => true], 201);
        }

        return back()->with('toast', ['id' => uniqid('t', true), 'message' => 'Report submitted.', 'variant' => 'success']);
    }
}
