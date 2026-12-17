<?php

use App\Domain\Forum\Models\ForumComment;
use App\Domain\Forum\Models\ForumFlag;
use App\Domain\Forum\Models\ForumPost;
use App\Domain\Forum\Models\ForumTopic;
use App\Domain\Admin\Services\Settings;
use App\Models\User;

it('allows admins to manage forum categories (topics)', function () {
    $admin = roleUser('admin');

    $this->actingAs($admin)
        ->get('/admin/forum')
        ->assertOk();

    // Create category
    $this->actingAs($admin)
        ->post('/admin/forum/topics', [
            'name' => 'Growth & Marketing',
            'slug' => 'growth-marketing',
            'description' => 'SEO, distribution, and user acquisition strategies.',
            'sort_order' => 15,
        ])
        ->assertRedirect();

    $topic = ForumTopic::where('slug', 'growth-marketing')->firstOrFail();
    expect($topic->name)->toBe('Growth & Marketing');

    // Update category
    $this->actingAs($admin)
        ->put("/admin/forum/topics/{$topic->id}", [
            'name' => 'Growth & Distribution',
            'slug' => 'growth-distribution',
            'description' => 'Updated description.',
            'sort_order' => 12,
        ])
        ->assertRedirect();

    $topic->refresh();
    expect($topic->name)->toBe('Growth & Distribution')
        ->and($topic->slug)->toBe('growth-distribution');

    // Delete empty category
    $this->actingAs($admin)
        ->delete("/admin/forum/topics/{$topic->id}")
        ->assertRedirect();

    expect(ForumTopic::find($topic->id))->toBeNull();
});

it('supports spam flagging, auto-hiding at threshold, and admin flag resolution', function () {
    $admin = roleUser('admin');
    $author = User::factory()->create(['email_verified_at' => now()]);
    $reporter1 = User::factory()->create(['email_verified_at' => now()]);
    $reporter2 = User::factory()->create(['email_verified_at' => now()]);
    $topic = ForumTopic::where('slug', 'general')->firstOrFail();

    // Set auto-hide threshold to 2
    app(Settings::class)->set('forum_auto_hide_flags_threshold', 2);

    $post = ForumPost::create([
        'topic_id' => $topic->id,
        'user_id' => $author->id,
        'title' => 'Buy cheap followers now',
        'slug' => 'buy-cheap-followers-now',
        'body' => 'Totally not spam post body.',
        'score' => 1,
    ]);

    // First flag keeps post visible
    $this->actingAs($reporter1)
        ->post("/forum/{$post->slug}/flag", [
            'reason' => 'spam',
            'details' => 'Obvious spam link',
        ])
        ->assertRedirect();

    $post->refresh();
    expect($post->hidden_at)->toBeNull();
    expect(ForumFlag::where('flaggable_id', $post->id)->count())->toBe(1);

    // Second unique flag hits threshold and auto-hides the post
    $this->actingAs($reporter2)
        ->post("/forum/{$post->slug}/flag", [
            'reason' => 'spam',
        ])
        ->assertRedirect();

    $post->refresh();
    expect($post->hidden_at)->not->toBeNull();

    // Hidden post returns 404 to regular users
    $this->actingAs($reporter1)
        ->get("/forum/{$post->slug}")
        ->assertNotFound();

    // Admin restores post via flag resolution
    $flag = ForumFlag::where('flaggable_id', $post->id)->firstOrFail();
    $this->actingAs($admin)
        ->post("/admin/forum/flags/{$flag->id}/resolve", [
            'action' => 'restore',
        ])
        ->assertRedirect();

    $post->refresh();
    expect($post->hidden_at)->toBeNull();
    expect(ForumFlag::where('flaggable_id', $post->id)->where('status', 'open')->count())->toBe(0);

    // Flagging a comment and admin hiding it
    $comment = ForumComment::create([
        'post_id' => $post->id,
        'user_id' => $author->id,
        'body' => 'Spam comment reply',
        'score' => 1,
    ]);

    $this->actingAs($reporter1)
        ->post("/forum/comments/{$comment->id}/flag", ['reason' => 'spam'])
        ->assertRedirect();

    $commentFlag = ForumFlag::where('flaggable_type', 'comment')->where('flaggable_id', $comment->id)->firstOrFail();

    $this->actingAs($admin)
        ->post("/admin/forum/flags/{$commentFlag->id}/resolve", ['action' => 'hide'])
        ->assertRedirect();

    $comment->refresh();
    expect($comment->hidden_at)->not->toBeNull();
});

it('enforces forum settings, blocked spam keywords, and allows authors to edit posts', function () {
    $admin = roleUser('admin');
    $author = User::factory()->create(['email_verified_at' => now()]);
    $topic = ForumTopic::where('slug', 'general')->firstOrFail();

    // Admin updates forum settings with blocked keyword and disables external links
    $this->actingAs($admin)
        ->put('/admin/forum/settings', [
            'forum_enabled' => true,
            'forum_allow_posts' => true,
            'forum_allow_comments' => true,
            'forum_allow_external_links' => false,
            'forum_auto_hide_flags_threshold' => 3,
            'forum_blocked_keywords' => "casino-bonus\nfree-crypto",
        ])
        ->assertRedirect();

    // Post containing blocked keyword is rejected
    $this->actingAs($author)
        ->post('/forum', [
            'topic_id' => $topic->id,
            'title' => 'Claim your casino-bonus today',
            'body' => 'Click here to win big.',
        ])
        ->assertSessionHasErrors('body');

    // Post with external link is rejected when forum_allow_external_links = false
    $this->actingAs($author)
        ->post('/forum', [
            'topic_id' => $topic->id,
            'title' => 'How I launched my micro-SaaS',
            'body' => 'Sharing lessons learned from my first 100 paying customers.',
            'link_url' => 'https://example.com',
        ])
        ->assertSessionHasErrors('link_url');

    // Valid post without external link succeeds
    $this->actingAs($author)
        ->post('/forum', [
            'topic_id' => $topic->id,
            'title' => 'How I launched my micro-SaaS',
            'body' => 'Sharing lessons learned from my first 100 paying customers.',
        ])
        ->assertRedirect();

    $post = ForumPost::where('title', 'How I launched my micro-SaaS')->firstOrFail();
    expect($post->link_url)->toBeNull();

    // Author can view edit page and update their post
    $this->actingAs($author)
        ->get("/forum/{$post->slug}/edit")
        ->assertOk();

    $this->actingAs($author)
        ->put("/forum/{$post->slug}", [
            'topic_id' => $topic->id,
            'title' => 'How I launched my micro-SaaS (Updated)',
            'body' => 'Updated lessons learned from my first 200 paying customers.',
        ])
        ->assertRedirect("/forum/{$post->slug}");

    $post->refresh();
    expect($post->title)->toBe('How I launched my micro-SaaS (Updated)');
});
