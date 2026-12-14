<?php

use App\Domain\Catalog\Models\Product;
use App\Domain\Launch\Actions\ActivateScheduledLaunches;
use App\Domain\Launch\Actions\ScheduleLaunch;
use App\Domain\Launch\Models\Launch;
use App\Domain\Launch\Models\LaunchComment;
use App\Domain\Launch\Services\LaunchSettings;
use App\Models\User;
use Illuminate\Support\Facades\DB;

function commentableLaunch(): Launch
{
    $owner = User::factory()->create();
    $product = Product::factory()->published()->create(['owner_id' => $owner->id]);
    $launch = app(ScheduleLaunch::class)->handle($owner, $product, [
        'launch_date' => LaunchSettings::today()->toDateString(),
        'tagline' => 'Discussion launch',
    ]);
    app(ActivateScheduledLaunches::class)->handle();

    return $launch->fresh();
}

it('lets verified users post comments and replies and updates comments_count', function () {
    $launch = commentableLaunch();
    $u1 = User::factory()->create();
    $u2 = User::factory()->create();

    $this->postJson("/launches/{$launch->slug}/comments", ['body' => 'Guest comment'])->assertUnauthorized();

    $root = $this->actingAs($u1)
        ->postJson("/launches/{$launch->slug}/comments", ['body' => 'Congrats on the launch!'])
        ->assertCreated()
        ->json();

    $reply = $this->actingAs($u2)
        ->postJson("/launches/{$launch->slug}/comments", ['body' => 'Thanks for trying it!', 'parent_id' => $root['id']])
        ->assertCreated()
        ->json();

    expect($reply['parent_id'])->toBe($root['id'])
        ->and($launch->fresh()->comments_count)->toBe(2);

    // Deleting a comment decrements count; non-author gets 403.
    $this->actingAs($u2)->deleteJson("/launch-comments/{$root['id']}")->assertForbidden();
    $this->actingAs($u1)->deleteJson("/launch-comments/{$root['id']}")->assertOk();
    expect($launch->fresh()->comments_count)->toBe(1);
});

it('likes and unlikes comments idempotently', function () {
    $launch = commentableLaunch();
    $author = User::factory()->create();
    $liker = User::factory()->create();

    $comment = LaunchComment::create(['launch_id' => $launch->id, 'user_id' => $author->id, 'body' => 'Nice launch!']);

    $this->actingAs($liker)->postJson("/launch-comments/{$comment->id}/like")
        ->assertOk()
        ->assertJson(['liked' => true, 'count' => 1]);

    $this->actingAs($liker)->postJson("/launch-comments/{$comment->id}/like")
        ->assertOk()
        ->assertJson(['liked' => true, 'count' => 1]);

    $this->actingAs($liker)->deleteJson("/launch-comments/{$comment->id}/like")
        ->assertOk()
        ->assertJson(['liked' => false, 'count' => 0]);

    expect($comment->fresh()->likes_count)->toBe(0);
});

it('allows reporting another user comment once and denies reporting own comment', function () {
    $launch = commentableLaunch();
    $author = User::factory()->create();
    $reporter = User::factory()->create();

    $comment = LaunchComment::create(['launch_id' => $launch->id, 'user_id' => $author->id, 'body' => 'Spammy text']);

    $this->actingAs($author)->postJson("/launch-comments/{$comment->id}/report", ['reason' => 'spam'])->assertForbidden();

    $this->actingAs($reporter)->postJson("/launch-comments/{$comment->id}/report", ['reason' => 'spam', 'details' => 'Promo link'])
        ->assertCreated()
        ->assertJson(['reported' => true]);

    // Second report by same user -> 422.
    $this->actingAs($reporter)->postJson("/launch-comments/{$comment->id}/report", ['reason' => 'spam'])
        ->assertUnprocessable();

    expect(DB::table('launch_comment_reports')->where('comment_id', $comment->id)->count())->toBe(1);
});
