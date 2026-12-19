<?php

use App\Domain\Forum\Models\ForumComment;
use App\Domain\Forum\Models\ForumPost;
use App\Domain\Forum\Models\ForumTopic;
use App\Models\User;
use Illuminate\Support\Carbon;
use Inertia\Testing\AssertableInertia as Assert;

/**
 * A post with three top-level comments whose score order differs from their age order,
 * plus two replies under the oldest one so ordering inside a thread is covered too.
 *
 * @return array{post: ForumPost, ids: array<string, int>}
 */
function postWithSortableComments(): array
{
    $user = User::factory()->create(['email_verified_at' => now()]);
    $topic = ForumTopic::where('slug', 'general')->firstOrFail();

    $post = ForumPost::create([
        'topic_id' => $topic->id,
        'user_id' => $user->id,
        'title' => 'Which AI note-takers do you use?',
        'slug' => 'which-ai-note-takers-do-you-use',
        'body' => 'Looking for recommendations.',
        'score' => 1,
    ]);

    $make = function (string $body, int $score, string $at, ?int $parentId = null) use ($post, $user): int {
        $comment = ForumComment::create([
            'post_id' => $post->id,
            'user_id' => $user->id,
            'parent_id' => $parentId,
            'body' => $body,
            'score' => $score,
        ]);
        $comment->forceFill(['created_at' => Carbon::parse($at), 'updated_at' => Carbon::parse($at)])->save();

        return $comment->id;
    };

    $ids = [];
    $ids['oldest'] = $make('oldest, mid score', 5, '2026-12-01 10:00:00');
    $ids['middle'] = $make('middle, top score', 9, '2026-12-02 10:00:00');
    $ids['newest'] = $make('newest, low score', 1, '2026-12-03 10:00:00');
    $ids['reply_old'] = $make('early reply, low score', 0, '2026-12-01 11:00:00', $ids['oldest']);
    $ids['reply_new'] = $make('late reply, high score', 4, '2026-12-04 11:00:00', $ids['oldest']);

    return ['post' => $post, 'ids' => $ids];
}

/** Top-level comment ids, and reply ids under the first comment that has replies. */
function commentOrder(array $comments): array
{
    $top = array_column($comments, 'id');
    $withReplies = collect($comments)->first(fn ($c) => count($c['replies']) > 0);

    return [$top, $withReplies ? array_column($withReplies['replies'], 'id') : []];
}

it('sorts comments by score by default (best)', function () {
    ['post' => $post, 'ids' => $ids] = postWithSortableComments();

    $this->get("/forum/{$post->slug}")
        ->assertOk()
        ->assertInertia(function (Assert $page) use ($ids) {
            $page->component('Forum/Show')->where('comment_sort', 'best');
            [$top, $replies] = commentOrder($page->toArray()['props']['comments']);
            expect($top)->toBe([$ids['middle'], $ids['oldest'], $ids['newest']]);
            expect($replies)->toBe([$ids['reply_new'], $ids['reply_old']]);
        });
});

it('sorts comments newest first with ?comments=new, inside threads too', function () {
    ['post' => $post, 'ids' => $ids] = postWithSortableComments();

    $this->get("/forum/{$post->slug}?comments=new")
        ->assertOk()
        ->assertInertia(function (Assert $page) use ($ids) {
            $page->where('comment_sort', 'new');
            [$top, $replies] = commentOrder($page->toArray()['props']['comments']);
            expect($top)->toBe([$ids['newest'], $ids['middle'], $ids['oldest']]);
            expect($replies)->toBe([$ids['reply_new'], $ids['reply_old']]);
        });
});

it('sorts comments oldest first with ?comments=old', function () {
    ['post' => $post, 'ids' => $ids] = postWithSortableComments();

    $this->get("/forum/{$post->slug}?comments=old")
        ->assertOk()
        ->assertInertia(function (Assert $page) use ($ids) {
            $page->where('comment_sort', 'old');
            [$top, $replies] = commentOrder($page->toArray()['props']['comments']);
            expect($top)->toBe([$ids['oldest'], $ids['middle'], $ids['newest']]);
            expect($replies)->toBe([$ids['reply_old'], $ids['reply_new']]);
        });
});

it('falls back to best for unknown or malformed sort values', function (string $query) {
    ['post' => $post, 'ids' => $ids] = postWithSortableComments();

    $this->get("/forum/{$post->slug}?{$query}")
        ->assertOk()
        ->assertInertia(function (Assert $page) use ($ids) {
            $page->where('comment_sort', 'best');
            [$top] = commentOrder($page->toArray()['props']['comments']);
            expect($top)->toBe([$ids['middle'], $ids['oldest'], $ids['newest']]);
        });
})->with([
    'unknown value' => ['comments=controversial'],
    'array value' => ['comments[]=new'],
    'sql-ish value' => ['comments=new%27%20OR%201%3D1'],
]);
