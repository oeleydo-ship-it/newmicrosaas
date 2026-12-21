<?php

use App\Domain\Admin\Services\Settings;
use App\Domain\Content\Automation\AutomationEngine;
use App\Domain\Content\Automation\GenerationRuns;
use App\Domain\Content\Models\BlogAiUsage;
use App\Domain\Content\Models\BlogAutomationSettings;
use App\Domain\Content\Models\BlogGenerationRun;
use App\Domain\Forum\Automation\ForumAutomation;
use App\Domain\Forum\Models\ForumAutomationSettings;
use App\Domain\Forum\Models\ForumPost;
use App\Domain\Forum\Models\ForumTopic;
use App\Support\Security\HttpTransport;
use App\Support\Security\SafeFetcher;
use App\Support\Security\TransportRequest;
use App\Support\Security\TransportResult;
use Illuminate\Support\Facades\Bus;
use Inertia\Testing\AssertableInertia as Page;
use Tests\Support\FakeBlogAi;
use Tests\Support\Ssrf\FakeDnsResolver;

const FORUM_SUMMARY = 'Acme released a model called Lantern that runs on ordinary laptops. It is free for small companies and works without a connection.';

beforeEach(fn () => $this->travelTo('2026-12-20 08:00:00'));

/** Forum automation on, blog automation off, no news. */
function forumAi(array $settings = []): array
{
    $ai = FakeBlogAi::install(['enabled' => false]);
    ForumAutomationSettings::current()->update($settings + ['news_enabled' => false, 'timezone' => 'UTC']);
    $owner = roleUser('super_admin');

    return [$ai, $owner];
}

function forumNews(): void
{
    $rss = '<?xml version="1.0"?><rss version="2.0"><channel><item><title>Acme ships Lantern</title><link>https://one.test/lantern</link><pubDate>Sat, 19 Dec 2026 09:00:00 +0000</pubDate><description>'.FORUM_SUMMARY.'</description></item></channel></rss>';
    $transport = new class($rss) implements HttpTransport
    {
        public function __construct(private string $rss) {}

        public function send(TransportRequest $request, callable $onHeaders, callable $onChunk): TransportResult
        {
            $headers = ['content-type' => 'application/rss+xml'];
            if ($onHeaders(200, $headers) !== false) {
                $onChunk($this->rss);
            }

            return new TransportResult(200, $headers, $request->pinnedIp);
        }
    };
    app()->instance(SafeFetcher::class, new SafeFetcher(new FakeDnsResolver(['one.test' => ['93.184.216.34']]), $transport));
    config(['blog.trends.feeds' => ['One' => 'https://one.test/feed']]);
}

function forumRun($owner): BlogGenerationRun
{
    return app(GenerationRuns::class)->startForumThread($owner, $owner)->refresh();
}

it('posts at the planned times from the account that switched it on, with a label', function () {
    [$ai, $owner] = forumAi();
    $this->actingAs($owner)->put('/admin/forum/automation/toggle', ['enabled' => true])->assertSessionHasNoErrors();
    expect(ForumAutomationSettings::current()->next_post_at->toDateTimeString())->toBe('2026-12-20 12:00:00'); // 9-21, two a day: 12:00 and 18:00

    app(AutomationEngine::class)->tick();
    expect($ai->calls)->toBe([]);

    $this->travelTo('2026-12-20 12:00:30');
    app(AutomationEngine::class)->tick();
    app(AutomationEngine::class)->tick();
    $post = ForumPost::query()->where('is_automated', true)->sole();
    expect($post->user_id)->toBe($owner->id)->and($post->score)->toBe(1)->and($post->topic->slug)->toBe('general')->and($post->votes()->sole()->user_id)->toBe($owner->id)
        ->and(ForumAutomationSettings::current()->next_post_at->toDateTimeString())->toBe('2026-12-20 18:00:00')
        ->and(BlogGenerationRun::query()->where('kind', 'forum')->sole()->status)->toBe('succeeded')
        ->and(BlogAiUsage::query()->where('operation', 'forum_thread')->sole()->status)->toBe('settled');

    $this->get("/forum/{$post->slug}")->assertInertia(fn (Page $p) => $p->where('post.is_automated', true));
    $this->get('/forum?sort=new')->assertInertia(fn (Page $p) => $p->where('posts.data', fn ($rows) => collect($rows)->firstWhere('id', $post->id)['is_automated'] === true));
});

it('spreads threads over the posting hours of the chosen timezone', function () {
    forumAi(['threads_per_day' => 3, 'start_hour' => 10, 'end_hour' => 22, 'timezone' => 'Asia/Dubai']);
    $times = [];
    for ($i = 0; $i < 4; $i++) {
        $slot = app(ForumAutomation::class)->nextSlot(ForumAutomationSettings::current());
        $times[] = $slot->setTimezone('Asia/Dubai')->format('d H:i');
        $this->travelTo($slot);
    }
    expect($times)->toBe(['20 16:00', '20 20:00', '21 12:00', '21 16:00']);
});

it('skips a time that was missed for long and does not pile up', function () {
    [$ai, $owner] = forumAi();
    app(ForumAutomation::class)->enable($owner);
    $this->travelTo('2026-12-23 16:00:00');
    app(ForumAutomation::class)->tick();
    expect($ai->calls)->toBe([])->and(ForumAutomationSettings::current()->next_post_at->toDateTimeString())->toBe('2026-12-23 18:00:00');
});

it('never posts from an account that is not a super admin any more', function () {
    [$ai, $owner] = forumAi();
    app(ForumAutomation::class)->enable($owner);
    $owner->roles()->detach();
    $this->travelTo('2026-12-20 12:00:00');
    app(ForumAutomation::class)->tick();
    expect($ai->calls)->toBe([])->and(ForumAutomationSettings::current()->enabled)->toBeFalse()->and(ForumAutomationSettings::current()->paused_reason)->toContain('no longer');
});

it('writes nothing while the forum or new posts are off', function (string $key) {
    [$ai, $owner] = forumAi();
    app(ForumAutomation::class)->enable($owner);
    app(Settings::class)->set($key, false);
    $this->travelTo('2026-12-20 12:00:00');
    app(ForumAutomation::class)->tick();
    expect($ai->calls)->toBe([]);
    $this->actingAs($owner)->post('/admin/forum/automation/post')->assertSessionHasErrors('enabled');
})->with(['forum_enabled', 'forum_allow_posts']);

it('stops a waiting thread when it is switched off', function () {
    [$ai, $owner] = forumAi();
    app(ForumAutomation::class)->enable($owner);
    $this->travelTo('2026-12-20 12:00:00');
    Bus::fake();
    app(ForumAutomation::class)->tick();
    $run = BlogGenerationRun::query()->where('kind', 'forum')->sole();
    expect(app(GenerationRuns::class)->startForumThread($owner))->toBeNull(); // one at a time
    app(ForumAutomation::class)->disable();
    expect($run->refresh()->status)->toBe('cancelled');
});

it('links the report a news thread rests on, then takes a lasting subject', function () {
    [$ai, $owner] = forumAi(['news_enabled' => true]);
    forumNews();
    $prompts = [];
    $ai->override['forum_thread'] = function (array $body) use (&$prompts) {
        $prompts[] = $body['messages'][1]['content'];

        return FakeBlogAi::thread(['reports' => [1, 7]]);
    };
    forumRun($owner);
    expect(ForumPost::query()->where('is_automated', true)->sole()->link_url)->toBe('https://one.test/lantern')->and($prompts[0])->toContain(FORUM_SUMMARY);
    forumRun($owner);
    expect(ForumPost::query()->where('is_automated', true)->latest('id')->first()->link_url)->toBeNull()->and($prompts[1])->not->toContain('Lantern');
});

it('does not post an answer that fails a check', function (array $thread, string $reason) {
    [$ai, $owner] = forumAi();
    app(Settings::class)->set('forum_blocked_keywords', 'casino');
    BlogAutomationSettings::current()->update(['topics_to_avoid' => ['gambling']]);
    ForumPost::query()->create(['topic_id' => ForumTopic::query()->value('id'), 'user_id' => $owner->id, 'title' => 'How do you price a new product?', 'slug' => 'price-x', 'body' => 'x']);
    $ai->override['forum_thread'] = fn () => FakeBlogAi::thread($thread);
    try {
        forumRun($owner);
    } catch (Throwable) {
        // the sync queue reports the failed job
    }
    $run = BlogGenerationRun::query()->where('kind', 'forum')->sole();
    expect(ForumPost::query()->where('is_automated', true)->exists())->toBeFalse()->and($run->state['rejected'][0])->toContain($reason);
})->with([
    'invented experience' => [['body' => "I tried this at my company.\n\n".FakeBlogAi::prose(80)], 'first person'],
    'duplicate' => [['title' => 'How do you price a new product'], 'too close'],
    'link' => [['body' => FakeBlogAi::prose(80).' See https://spam.test now.'], 'link'],
    'too short' => [['body' => 'What do you think?'], 'words'],
    'spam word' => [['title' => 'Would a casino theme help sales?'], 'spam filter'],
    'topic to avoid' => [['title' => 'Can gambling mechanics help sales?'], 'gambling'],
    'other category' => [['category' => 'product-launches'], 'category'],
]);

it('keeps only plain formatting from the model', function () {
    [$ai, $owner] = forumAi();
    $ai->override['forum_thread'] = fn () => FakeBlogAi::thread(['body' => FakeBlogAi::prose(80)."\n\n<script>alert(1)</script>\n\n- **one**\n- [two](javascript:alert(1)) ![x](https://evil.test/p.gif)"]);
    forumRun($owner);
    $body = ForumPost::query()->where('is_automated', true)->sole()->body;
    expect($body)->toContain('<strong>one</strong>')->not->toContain('<script')->not->toContain('javascript:')->not->toContain('<img')->not->toContain('<a ');
});

it('respects the monthly AI budget', function () {
    [$ai, $owner] = forumAi();
    BlogAutomationSettings::current()->update(['monthly_budget_micros' => 1]);
    try {
        forumRun($owner);
    } catch (Throwable) {
    }
    expect($ai->calls)->toBe([])->and(BlogGenerationRun::query()->where('kind', 'forum')->sole()->error_code)->toBe('budget');
    $this->actingAs($owner)->get('/admin/forum/automation')->assertInertia(fn (Page $p) => $p->where('automation.failure', fn ($m) => str_contains($m, 'budget')));
});

it('is only for super admins and saves its settings', function () {
    [, $owner] = forumAi();
    foreach (['admin', 'moderator', 'user'] as $role) {
        $this->actingAs(roleUser($role));
        $this->get('/admin/forum/automation')->assertForbidden();
        $this->put('/admin/forum/automation/toggle', ['enabled' => true])->assertForbidden();
        $this->post('/admin/forum/automation/post')->assertForbidden();
    }
    $form = ['threads_per_day' => 4, 'start_hour' => 8, 'end_hour' => 24, 'timezone' => 'Asia/Dubai', 'topic_ids' => [ForumTopic::query()->where('slug', 'help')->value('id')], 'news_enabled' => true, 'guidance' => 'Pricing'];
    $this->actingAs($owner)->put('/admin/forum/automation', $form)->assertSessionHasNoErrors();
    $this->get('/admin/forum/automation')->assertInertia(fn (Page $p) => $p->component('Admin/Forum/Automation')->where('settings.threads_per_day', 4)->where('settings.topic_ids', $form['topic_ids'])->where('automation.enabled', false)->missing('ai.key'));
    $this->put('/admin/forum/automation', ['threads_per_day' => 50, 'end_hour' => 8, 'topic_ids' => []] + $form)->assertSessionHasErrors(['threads_per_day', 'end_hour', 'topic_ids']);
});

it('cannot be switched on without an AI key', function () {
    config(['ai.openai.api_key' => '']);
    $this->actingAs(roleUser('super_admin'))->put('/admin/forum/automation/toggle', ['enabled' => true])->assertSessionHasErrors('enabled');
    expect(ForumAutomationSettings::current()->enabled)->toBeFalse();
});
