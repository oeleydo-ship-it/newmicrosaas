<?php

use App\Domain\Admin\Services\Settings;
use App\Domain\Catalog\Services\HomeFeed;
use App\Domain\Forum\Models\ForumComment;
use App\Domain\Forum\Models\ForumPost;
use App\Domain\Forum\Models\ForumTopic;
use App\Domain\Forum\Services\TrendingThreads;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    HomeFeed::forget();
    TrendingThreads::forget();
});

function trendingPost(string $title, array $attrs = [], ?string $createdAt = null): ForumPost
{
    $author = User::query()->first() ?? User::factory()->create(['email_verified_at' => now()]);

    $post = ForumPost::create(array_merge([
        'topic_id' => ForumTopic::where('slug', 'general')->firstOrFail()->id,
        'user_id' => $author->id,
        'title' => $title,
        'slug' => Str::slug($title).'-'.Str::random(5),
        'body' => 'Body for '.$title,
        'score' => 1,
    ], $attrs));

    if ($createdAt !== null) {
        $post->forceFill(['created_at' => Carbon::parse($createdAt), 'updated_at' => Carbon::parse($createdAt)])->save();
    }

    return $post->fresh();
}

function trendingReply(ForumPost $post, string $at, array $attrs = []): ForumComment
{
    $comment = ForumComment::create(array_merge([
        'post_id' => $post->id,
        'user_id' => $post->user_id,
        'body' => 'A reply',
    ], $attrs));
    $comment->forceFill(['created_at' => Carbon::parse($at), 'updated_at' => Carbon::parse($at)])->save();
    $post->increment('comments_count');

    return $comment;
}

it('shows trending threads on the homepage with title, link, votes and replies', function () {
    $post = trendingPost('Best AI meeting notes tool?', ['score' => 7]);
    trendingReply($post, now()->subMinutes(10)->toDateTimeString());

    $this->get('/')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('Home')
        ->has('trendingThreads', 1)
        ->where('trendingThreads.0.title', 'Best AI meeting notes tool?')
        ->where('trendingThreads.0.href', '/forum/'.$post->slug)
        ->where('trendingThreads.0.score', 7)
        ->where('trendingThreads.0.comments_count', 1)
        ->where('trendingThreads.0.topic.slug', 'general'));
});

it('returns an empty list (the empty state) when no discussion is active', function () {
    trendingPost('Ancient thread', [], now()->subDays(TrendingThreads::WINDOW_DAYS + 5)->toDateTimeString());

    $this->get('/')->assertOk()->assertInertia(fn (Assert $page) => $page->where('trendingThreads', []));
});

it('hides the widget entirely when the forum is disabled', function () {
    trendingPost('Would be trending');
    app(Settings::class)->set('forum_enabled', false);

    $this->get('/')->assertOk()->assertInertia(fn (Assert $page) => $page->where('trendingThreads', null));
});

it('excludes hidden, deleted and locked threads', function () {
    trendingPost('Visible thread');
    trendingPost('Hidden by moderation')->forceFill(['hidden_at' => now()])->save();
    trendingPost('Soft deleted')->delete();
    trendingPost('Locked thread', ['is_locked' => true]);

    expect(array_column(TrendingThreads::build(), 'title'))->toBe(['Visible thread']);
});

it('ranks by recent activity: a fresh reply revives an older thread', function () {
    $old = trendingPost('Older but active', ['score' => 2], now()->subDays(6)->toDateTimeString());
    trendingReply($old, now()->subMinutes(5)->toDateTimeString());
    trendingReply($old, now()->subMinutes(3)->toDateTimeString());
    trendingPost('Newer but quiet', ['score' => 2], now()->subDays(2)->toDateTimeString());

    expect(array_column(TrendingThreads::build(), 'title'))->toBe(['Older but active', 'Newer but quiet']);
});

it('ignores hidden replies when measuring activity', function () {
    $old = trendingPost('Only a hidden reply', [], now()->subDays(TrendingThreads::WINDOW_DAYS + 2)->toDateTimeString());
    trendingReply($old, now()->subMinute()->toDateTimeString(), ['hidden_at' => now()]);

    expect(TrendingThreads::build())->toBe([]);
});

it('prefers more votes and replies among equally recent threads and caps the list', function () {
    $at = now()->subHour()->toDateTimeString();
    foreach (range(1, 7) as $i) {
        trendingPost("Thread {$i}", ['score' => $i], $at);
    }

    $titles = array_column(TrendingThreads::build(), 'title');
    expect($titles)->toHaveCount(TrendingThreads::LIMIT)
        ->and($titles[0])->toBe('Thread 7')
        ->and($titles[4])->toBe('Thread 3');
});

it('refreshes the cached widget when a thread is created', function () {
    $user = User::factory()->create(['email_verified_at' => now()]);
    expect(TrendingThreads::forHome())->toBe([]);

    $this->actingAs($user)->post('/forum', [
        'topic_id' => ForumTopic::where('slug', 'general')->firstOrFail()->id,
        'title' => 'Fresh discussion appears on home',
        'body' => '<p>What are you all building this week?</p>',
    ])->assertRedirect();

    expect(array_column(TrendingThreads::forHome(), 'title'))->toContain('Fresh discussion appears on home');
});
