<?php

use App\Domain\Admin\Services\Settings;
use App\Domain\Forum\Models\ForumComment;
use App\Domain\Forum\Models\ForumPost;
use App\Domain\Forum\Models\ForumTopic;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

function richMember(): User
{
    return User::factory()->create(['email_verified_at' => now()]);
}

function generalTopicId(): int
{
    return ForumTopic::where('slug', 'general')->firstOrFail()->id;
}

function fakeForumDisk(): void
{
    Storage::fake((string) config('screenshots.disk', 'local'));
}

/** Uploads a real image through the endpoint and returns its /media/forum/... url. */
function uploadForumImage($test, User $user): string
{
    return $test->actingAs($user)
        ->post('/forum/upload-image', ['file' => UploadedFile::fake()->image('Screenshot 2026.png', 1600, 900)])
        ->assertOk()
        ->json('url');
}

it('uploads an image, re-encodes it and serves it back', function () {
    fakeForumDisk();
    $user = richMember();

    $url = uploadForumImage($this, $user);

    expect($url)->toMatch('#^/media/forum/img-[a-f0-9]{16}\.(webp|png|jpg|gif)$#');
    Storage::disk((string) config('screenshots.disk', 'local'))->assertExists('forum/'.basename($url));

    $this->get($url)
        ->assertOk()
        ->assertHeader('X-Content-Type-Options', 'nosniff');

    // Re-encoded and capped at 1200px on the long edge.
    $bytes = Storage::disk((string) config('screenshots.disk', 'local'))->get('forum/'.basename($url));
    [$w] = getimagesizefromstring($bytes);
    expect($w)->toBeLessThanOrEqual(1200);
});

it('refuses uploads that are not images, and guests', function () {
    fakeForumDisk();

    $this->post('/forum/upload-image', ['file' => UploadedFile::fake()->image('a.png')])
        ->assertRedirect('/login');

    $this->actingAs(richMember())
        ->postJson('/forum/upload-image', ['file' => UploadedFile::fake()->create('evil.php', 10, 'application/x-php')])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('file');

    $this->actingAs(richMember())
        ->postJson('/forum/upload-image', ['file' => UploadedFile::fake()->create('logo.svg', 2, 'image/svg+xml')])
        ->assertUnprocessable();
});

it('publishes a rich post with image and video and shows them in the feed and on the post', function () {
    fakeForumDisk();
    $user = richMember();
    $image = uploadForumImage($this, $user);

    $this->actingAs($user)->post('/forum', [
        'topic_id' => generalTopicId(),
        'title' => 'Demo of my AI note taker',
        'body' => '<h2>What it does</h2><p>It <strong>summarises</strong> meetings.</p><script>alert(1)</script>'
            .'<p><a href="https://example.com">site</a></p>',
        'image_url' => $image,
        'video_url' => 'https://youtu.be/dQw4w9WgXcQ',
    ])->assertRedirect();

    $post = ForumPost::where('title', 'Demo of my AI note taker')->firstOrFail();
    expect($post->image_url)->toBe($image)
        ->and($post->video_url)->toBe('https://youtu.be/dQw4w9WgXcQ')
        ->and($post->body)->toContain('<strong>summarises</strong>')
        ->not->toContain('<script')
        ->toContain('rel="ugc nofollow noopener noreferrer"');

    $this->get('/forum')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('Forum/Index')
        ->where('posts.data.0.title', 'Demo of my AI note taker')
        ->where('posts.data.0.image_url', $image)
        ->where('posts.data.0.video.provider', 'youtube')
        ->where('posts.data.0.video.embed_url', 'https://www.youtube-nocookie.com/embed/dQw4w9WgXcQ?rel=0')
        // Excerpt is readable text, not markup.
        ->where('posts.data.0.excerpt', 'What it does It summarises meetings. site'));

    $this->get("/forum/{$post->slug}")->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('Forum/Show')
        ->where('post.image_url', $image)
        ->where('post.video.id', 'dQw4w9WgXcQ')
        ->where('post.body_html', fn (string $html) => str_contains($html, '<h2>What it does</h2>') && ! str_contains($html, 'script')));
});

it('uses the first image inside the text as the feed image when there is no cover', function () {
    fakeForumDisk();
    $user = richMember();
    $inline = uploadForumImage($this, $user);

    $this->actingAs($user)->post('/forum', [
        'topic_id' => generalTopicId(),
        'title' => 'Screenshot inside the text',
        'body' => '<p>Look at this dashboard I built:</p><figure><img src="'.$inline.'" alt="dash"></figure>',
    ])->assertRedirect();

    $this->get('/forum?sort=new')->assertInertia(fn (Assert $page) => $page
        ->where('posts.data.0.title', 'Screenshot inside the text')
        ->where('posts.data.0.image_url', $inline)
        ->where('posts.data.0.video', null));
});

it('rejects unsupported video links and images that were not uploaded here', function () {
    $user = richMember();
    $base = ['topic_id' => generalTopicId(), 'title' => 'Bad media post', 'body' => '<p>Enough text for a post.</p>'];

    $this->actingAs($user)->post('/forum', $base + ['video_url' => 'https://evil.test/watch?v=dQw4w9WgXcQ'])
        ->assertSessionHasErrors('video_url');

    $this->actingAs($user)->post('/forum', $base + ['image_url' => 'https://tracker.test/pixel.gif'])
        ->assertSessionHasErrors('image_url');

    $this->actingAs($user)->post('/forum', $base + ['image_url' => '/media/forum/../../.env'])
        ->assertSessionHasErrors('image_url');

    expect(ForumPost::where('title', 'Bad media post')->exists())->toBeFalse();
});

it('counts readable text, not markup, toward the minimum length', function () {
    $this->actingAs(richMember())->post('/forum', [
        'topic_id' => generalTopicId(),
        'title' => 'Markup only',
        'body' => '<p><strong></strong></p><p><br></p><ul><li></li></ul>',
    ])->assertSessionHasErrors('body');
});

it('blocks links inside the text when admins disabled external links', function () {
    app(Settings::class)->set('forum_allow_external_links', false);
    $base = ['topic_id' => generalTopicId(), 'title' => 'Sneaky link post'];

    $this->actingAs(richMember())->post('/forum', $base + [
        'body' => '<p>Totally organic <a href="https://spam.test">recommendation</a> here.</p>',
    ])->assertSessionHasErrors('body');

    // Links within the site are still fine.
    $this->actingAs(richMember())->post('/forum', $base + [
        'body' => '<p>Compare with <a href="/products/notion">Notion</a> in the directory.</p>',
    ])->assertSessionHasNoErrors();
});

it('lets the author edit media, and keeps it when an older form omits the fields', function () {
    fakeForumDisk();
    $user = richMember();
    $image = uploadForumImage($this, $user);

    $this->actingAs($user)->post('/forum', [
        'topic_id' => generalTopicId(),
        'title' => 'Editable media post',
        'body' => '<p>First version of the text.</p>',
        'image_url' => $image,
        'video_url' => 'https://vimeo.com/76979871',
    ]);
    $post = ForumPost::where('title', 'Editable media post')->firstOrFail();

    $this->actingAs($user)->get("/forum/{$post->slug}/edit")->assertInertia(fn (Assert $page) => $page
        ->where('post.image_url', $image)
        ->where('post.video_url', 'https://vimeo.com/76979871'));

    // Form without the media keys: media untouched.
    $this->actingAs($user)->put("/forum/{$post->slug}", [
        'topic_id' => generalTopicId(),
        'title' => 'Editable media post',
        'body' => '<p>Second <em>version</em> of the text.</p>',
    ])->assertRedirect();
    expect($post->fresh())->image_url->toBe($image)->video_url->toBe('https://vimeo.com/76979871');

    // Clearing them explicitly removes them.
    $this->actingAs($user)->put("/forum/{$post->slug}", [
        'topic_id' => generalTopicId(),
        'title' => 'Editable media post',
        'body' => '<p>Third version of the text.</p>',
        'image_url' => '',
        'video_url' => '',
    ])->assertRedirect();
    expect($post->fresh())->image_url->toBeNull()->video_url->toBeNull();
});

it('accepts rich text comments and sanitizes them', function () {
    $user = richMember();
    $this->actingAs($user)->post('/forum', [
        'topic_id' => generalTopicId(),
        'title' => 'Post for rich comments',
        'body' => '<p>Comment below with formatting.</p>',
    ]);
    $post = ForumPost::where('title', 'Post for rich comments')->firstOrFail();

    $this->actingAs($user)->post("/forum/{$post->slug}/comments", [
        'body' => '<p>I agree, <strong>especially</strong>:</p><ul><li>speed</li></ul><img src="x" onerror="alert(1)">',
    ])->assertRedirect();

    $comment = ForumComment::where('post_id', $post->id)->firstOrFail();
    expect($comment->body)->toContain('<strong>especially</strong>')->toContain('<li>speed</li>')
        ->not->toContain('onerror')->not->toContain('<img');

    $this->get("/forum/{$post->slug}")->assertInertia(fn (Assert $page) => $page
        ->where('comments.0.body_html', fn (string $html) => str_contains($html, '<strong>especially</strong>')));

    // An empty formatted comment is refused.
    $this->actingAs($user)->post("/forum/{$post->slug}/comments", ['body' => '<p><br></p>'])
        ->assertSessionHasErrors('body');
});

it('still renders older plain-text posts and comments safely', function () {
    $user = richMember();
    $post = ForumPost::create([
        'topic_id' => generalTopicId(),
        'user_id' => $user->id,
        'title' => 'Legacy plain post',
        'slug' => 'legacy-plain-post',
        'body' => "Line one: 2 < 3 & 5 > 4\nline two",
        'score' => 1,
    ]);
    ForumComment::create(['post_id' => $post->id, 'user_id' => $user->id, 'body' => 'plain "comment" <3', 'score' => 1]);

    $this->get('/forum/legacy-plain-post')->assertInertia(fn (Assert $page) => $page
        ->where('post.body_html', "<p>Line one: 2 &lt; 3 &amp; 5 &gt; 4<br>\nline two</p>")
        ->where('comments.0.body_html', '<p>plain &quot;comment&quot; &lt;3</p>')
        ->where('post.image_url', null)
        ->where('post.video', null));
});

it('allows only the supported video players to be framed', function () {
    $csp = $this->get('/forum')->headers->get('Content-Security-Policy');

    expect($csp)->toContain("frame-src 'self' https://www.youtube-nocookie.com https://player.vimeo.com https://www.loom.com")
        ->toContain("frame-ancestors 'none'");
});
