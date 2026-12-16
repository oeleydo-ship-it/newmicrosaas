<?php

use App\Domain\Forum\Models\ForumComment;
use App\Domain\Forum\Models\ForumPost;
use App\Domain\Forum\Models\ForumTopic;
use App\Models\User;

function makeForumUser(?string $role = null): User
{
    if ($role !== null) {
        return roleUser($role);
    }

    return User::factory()->create(['email_verified_at' => now()]);
}

it('lists seeded topics, creates posts, and supports up/down voting score math', function () {
    $author = makeForumUser();
    $voter = makeForumUser();
    $topic = ForumTopic::where('slug', 'general')->firstOrFail();

    // Guest can view forum index
    $this->get('/forum')->assertOk();
    $this->get('/forum/t/general')->assertOk();

    // Author creates a post (auto-upvoted with score 1)
    $this->actingAs($author)
        ->post('/forum', [
            'topic_id' => $topic->id,
            'title' => 'Best AI coding assistants in 2026',
            'body' => 'What tools are everyone using for large Laravel + TypeScript monorepos?',
        ])
        ->assertRedirect();

    $post = ForumPost::where('title', 'Best AI coding assistants in 2026')->firstOrFail();
    expect($post->score)->toBe(1);

    // Second user upvotes -> score 2
    $this->actingAs($voter)
        ->postJson("/forum/{$post->slug}/vote", ['value' => 1])
        ->assertOk()
        ->assertJson(['vote' => 1, 'score' => 2]);

    // Second user switches to downvote -> score 0
    $this->actingAs($voter)
        ->postJson("/forum/{$post->slug}/vote", ['value' => -1])
        ->assertOk()
        ->assertJson(['vote' => -1, 'score' => 0]);

    // Second user clears vote -> score 1
    $this->actingAs($voter)
        ->postJson("/forum/{$post->slug}/vote", ['value' => 0])
        ->assertOk()
        ->assertJson(['vote' => 0, 'score' => 1]);

    // Hot, New, Top sorts all render cleanly
    $this->get('/forum?sort=hot')->assertOk();
    $this->get('/forum?sort=new')->assertOk();
    $this->get('/forum?sort=top')->assertOk();
});

it('supports nested threaded comments, comment voting, locking, pinning, and authorization', function () {
    $author = makeForumUser();
    $other = makeForumUser();
    $mod = makeForumUser('moderator');
    $topic = ForumTopic::where('slug', 'ai-workflows')->firstOrFail();

    $post = ForumPost::create([
        'topic_id' => $topic->id,
        'user_id' => $author->id,
        'title' => 'Workflow thread',
        'slug' => 'workflow-thread-abc123',
        'body' => 'Share your favorite AI automation workflows here.',
        'score' => 1,
    ]);

    // Root comment
    $this->actingAs($other)
        ->post("/forum/{$post->slug}/comments", ['body' => 'Great question! Here is my setup.'])
        ->assertRedirect();

    $root = ForumComment::where('post_id', $post->id)->firstOrFail();
    expect($root->score)->toBe(1);

    // Nested reply
    $this->actingAs($author)
        ->post("/forum/{$post->slug}/comments", [
            'body' => 'Thanks for sharing that!',
            'parent_id' => $root->id,
        ])
        ->assertRedirect();

    $post->refresh();
    expect($post->comments_count)->toBe(2);

    // Vote on root comment
    $this->actingAs($author)
        ->postJson("/forum/comments/{$root->id}/vote", ['value' => 1])
        ->assertOk()
        ->assertJson(['vote' => 1, 'score' => 2]);

    // Show page renders nested comments
    $this->get("/forum/{$post->slug}")->assertOk();

    // Non-moderator cannot pin or lock
    $this->actingAs($other)->post("/forum/{$post->slug}/pin")->assertForbidden();
    $this->actingAs($other)->post("/forum/{$post->slug}/lock")->assertForbidden();

    // Moderator pins and locks
    $this->actingAs($mod)->post("/forum/{$post->slug}/pin")->assertRedirect();
    $this->actingAs($mod)->post("/forum/{$post->slug}/lock")->assertRedirect();
    $post->refresh();
    expect($post->is_pinned)->toBeTrue();
    expect($post->is_locked)->toBeTrue();

    // Locked post blocks regular member from commenting
    $this->actingAs($other)
        ->post("/forum/{$post->slug}/comments", ['body' => 'Trying to comment while locked.'])
        ->assertForbidden();

    // Unrelated user cannot delete author's post
    $this->actingAs($other)->delete("/forum/{$post->slug}")->assertForbidden();

    // Author can delete own post
    $this->actingAs($author)->delete("/forum/{$post->slug}")->assertRedirect('/forum');
    expect(ForumPost::whereKey($post->id)->exists())->toBeFalse();
});
