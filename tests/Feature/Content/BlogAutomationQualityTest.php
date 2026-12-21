<?php

use App\Domain\Admin\Services\Settings;
use App\Domain\Content\Automation\ArticleHtml;
use App\Domain\Content\Automation\AutomationEngine;
use App\Domain\Content\Automation\GenerationRuns;
use App\Domain\Content\Automation\TopicBacklog;
use App\Domain\Content\Automation\WorkerProbe;
use App\Domain\Content\Enums\BlogScheduleStatus as S;
use App\Domain\Content\Models\BlogAiUsage;
use App\Domain\Content\Models\BlogAutomationSettings;
use App\Domain\Content\Models\BlogGenerationRun;
use App\Domain\Content\Models\BlogGenerationSchedule;
use App\Domain\Content\Models\BlogPost;
use App\Domain\Content\Models\BlogTopic;
use App\Notifications\BlogAutomationAlert;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\Support\FakeBlogAi;

beforeEach(function () {
    Storage::fake('local');
    Storage::fake('public');
    $this->travelTo('2026-12-20 10:00:00');
});

/** Writes one article through the whole pipeline and returns its calendar entry. */
function blogWrite(string $title = 'Invoice reminders for freelancers', array $options = []): BlogGenerationSchedule
{
    $topic = app(TopicBacklog::class)->add(['title' => $title, 'primary_keyword' => mb_strtolower(implode(' ', array_slice(explode(' ', $title), 0, 2)))], 'manual');
    $entry = BlogGenerationSchedule::query()->create(['slot_key' => 'manual:'.uniqid(), 'origin' => 'manual', 'status' => S::Planned, 'blog_topic_id' => $topic->id, 'generate_at' => now(), 'timezone' => 'UTC', 'options' => $options]);
    app(GenerationRuns::class)->start($entry);

    return $entry->refresh();
}

it('stops before the monthly budget is exceeded and goes on in the next month', function () {
    $ai = FakeBlogAi::install(['enabled' => false, 'monthly_budget_micros' => 60_000]);
    // One call at a time is reserved at its worst case, so the limit can never be passed, not even by parallel jobs.
    $entry = blogWrite();
    expect($entry->status)->toBe(S::Failed)->and($entry->error_code)->toBe('budget');
    expect((int) BlogAiUsage::query()->sum('cost_micros'))->toBeLessThanOrEqual(60_000);
    $calls = count($ai->calls);

    app(AutomationEngine::class)->tick();
    expect(count($ai->calls))->toBe($calls);

    BlogAutomationSettings::current()->update(['monthly_budget_micros' => 5_000_000]);
    $this->travelTo('2027-01-01 00:10:00');
    expect(app(GenerationRuns::class)->start($entry->refresh()))->toBe('started')->and($entry->refresh()->status)->toBe(S::Scheduled);
    expect(BlogAiUsage::query()->distinct()->pluck('month')->sort()->values()->all())->toHaveCount($calls > 0 ? 2 : 1);
});

it('records the tokens and the cost the provider reports', function () {
    FakeBlogAi::install(['enabled' => false]);
    blogWrite();
    $run = BlogGenerationRun::query()->sole();
    $usage = BlogAiUsage::query()->get();
    expect($usage->pluck('status')->unique()->all())->toBe(['settled'])->and($run->input_tokens)->toBe(1000 * $usage->count())->and($run->output_tokens)->toBe(2000 * $usage->count())
        ->and($run->cost_micros)->toBe((int) $usage->sum('cost_micros'))->toBeGreaterThan(0);
});

it('keeps articles for approval in manual mode, and publishes them once approved', function () {
    FakeBlogAi::install(['enabled' => false, 'mode' => 'manual']);
    $entry = blogWrite();
    $post = BlogPost::query()->sole();
    expect($post->status)->toBe('review')->and($entry->status)->toBe(S::AwaitingApproval);
    $this->travel(3)->days();
    app(AutomationEngine::class)->tick();
    expect($post->refresh()->status)->toBe('review');
    $this->get('/blog/'.$post->slug)->assertNotFound();

    $this->actingAs(roleUser('user'))->post("/admin/blog/{$post->id}/approve", ['publish' => 'now'])->assertForbidden();
    $this->actingAs($admin = roleUser('admin'))->post("/admin/blog/{$post->id}/approve", ['publish' => 'now'])->assertRedirect();
    expect($post->refresh()->status)->toBe('published')->and($post->approved_by)->toBe($admin->id)->and($entry->refresh()->status)->toBe(S::Published);
});

it('publishes at once in immediate mode', function () {
    FakeBlogAi::install(['enabled' => false, 'mode' => 'immediate']);
    expect(blogWrite()->status)->toBe(S::Published)->and(BlogPost::query()->sole()->published_at->toDateTimeString())->toBe('2026-12-20 10:00:00');
});

it('revises a weak article once and then sends it to the review queue instead of publishing it', function () {
    $ai = FakeBlogAi::install(['enabled' => false, 'mode' => 'immediate']);
    $bad = FakeBlogAi::article(5)."\n\nStudies show that 87% of teams fail. According to Forbes, everyone agrees.";
    $ai->override['write'] = fn () => ['markdown' => $bad];
    $ai->override['revise'] = fn () => ['markdown' => $bad];
    $entry = blogWrite();
    $post = BlogPost::query()->sole();
    expect($ai->count('revise'))->toBe(1)->and($post->status)->toBe('review')->and($entry->status)->toBe(S::AwaitingApproval)->and($post->validation['passed'])->toBeFalse();
    expect(collect($post->validation['checks'])->where('status', 'fail')->pluck('key')->all())->toContain('claims');
});

it('does not publish what the reviewer finds irrelevant or unsafe', function () {
    $ai = FakeBlogAi::install(['enabled' => false, 'mode' => 'immediate']);
    $ai->override['review'] = fn () => ['relevance' => 20, 'issues' => []];
    blogWrite();
    expect(BlogPost::query()->sole()->status)->toBe('review');
});

it('never lets script, foreign links or invented pages into an article', function () {
    $html = ArticleHtml::fromMarkdown("## Title\n\n<script>alert(1)</script>\n\n[bad](javascript:alert(1)) [out](https://evil.example/x) [gone](/blog/not-there) [ok](/discover)\n\n<img src=x onerror=alert(1)>");
    expect($html)->not->toContain('<script')->not->toContain('javascript:')->not->toContain('onerror');
    [$clean, $removed] = app(ArticleHtml::class)->cleanLinks($html);
    expect($clean)->not->toContain('evil.example')->not->toContain('/blog/not-there')->toContain('href="/discover"')->and($removed)->toContain('/blog/not-there');
});

it('refuses topics that are the same or nearly the same', function () {
    $topics = app(TopicBacklog::class);
    expect($topics->add(['title' => 'How to choose the best CRM for small teams'], 'manual'))->not->toBeNull()
        ->and($topics->add(['title' => 'How to Choose the Best CRM for Small Teams!'], 'manual'))->toBeNull()
        ->and($topics->add(['title' => 'Choosing the best CRM for a small team'], 'ai'))->toBeNull()
        ->and($topics->add(['title' => 'Email newsletter tools compared'], 'manual'))->not->toBeNull();
    // No search volume or difficulty is ever made up.
    expect(BlogTopic::query()->whereNotNull('search_volume')->orWhereNotNull('keyword_difficulty')->count())->toBe(0);
});

it('adds a featured image with alternative text, and goes on without one when the image service fails', function () {
    $ai = FakeBlogAi::install(['enabled' => false, 'image_provider' => 'openai', 'image_model' => array_key_first(config('blog.providers.openai.image_models'))]);
    $gd = imagecreatetruecolor(1536, 1024);
    ob_start();
    imagepng($gd);
    $png = base64_encode(ob_get_clean());
    $ai->override['image'] = fn () => Http::response(['data' => [['b64_json' => $png]], 'usage' => ['input_tokens' => 50, 'output_tokens' => 1000]]);
    blogWrite();
    $post = BlogPost::query()->sole();
    expect($post->cover_image_url)->toStartWith('/media/')->and($post->cover_image_alt)->toBe('A tidy desk with a laptop')->and($post->status)->toBe('scheduled');

    $ai->override['image'] = fn () => FakeBlogAi::error(400);
    $entry = blogWrite('Choosing helpdesk software');
    expect($entry->status)->toBe(S::Scheduled)->and($entry->post->cover_image_url)->toBeNull();
});

it('rewrites one section and leaves the rest alone', function () {
    $ai = FakeBlogAi::install(['enabled' => false, 'mode' => 'manual']);
    blogWrite();
    $post = BlogPost::query()->sole();
    $before = ArticleHtml::sections($post->content);
    $this->actingAs(roleUser('admin'))->post("/admin/blog/{$post->id}/sections", ['section' => 2, 'instructions' => 'Shorter'])->assertSessionHasNoErrors();
    $after = ArticleHtml::sections($post->refresh()->content);
    expect($ai->count('section'))->toBe(1)->and(count($after))->toBe(count($before))->and($after[2])->not->toBe($before[2])->and($after[1])->toBe($before[1])->and($after[3])->toBe($before[3]);
});

it('tells the super admins about repeated failures, a used-up budget and stopped workers, once each', function () {
    Notification::fake();
    $ai = FakeBlogAi::install();
    $super = roleUser('super_admin');
    $alerts = fn () => Notification::sent($super, BlogAutomationAlert::class, fn ($n, $channels) => $channels === ['database'])->count(); // each one is mailed as well
    $ai->override['outline'] = fn () => FakeBlogAi::error(401);
    foreach (['Invoice reminders for freelancers', 'Choosing helpdesk software', 'Landing page copy that converts'] as $title) {
        blogWrite($title);
        $this->travel(1)->minutes();
    }
    app(AutomationEngine::class)->tick();
    app(AutomationEngine::class)->tick();
    expect($alerts())->toBe(1);

    $this->mock(WorkerProbe::class, fn ($m) => $m->shouldReceive('check')->andReturn(['status' => 'stopped', 'missing' => ['blog-generation']])->shouldReceive('sizes')->andReturn([]));
    $this->travel(20)->minutes();
    foreach (range(1, 10) as $i) {
        app(AutomationEngine::class)->tick();
        $this->travel(2)->minutes();
    }
    expect($alerts())->toBe(2);
});

it('always uses the model, key and address of the site AI, also for a run queued with another model', function () {
    FakeBlogAi::install(['enabled' => false, 'provider' => 'openai', 'model' => 'gpt-6.2-sol']);
    $site = app(Settings::class);
    $site->set('ai_model', 'deepseek-flash');
    $site->set('openai_base_url', 'https://api.deepseek.com/v1');
    $site->set('openai_api_key', 'site-key-1', secret: true);
    // DeepSeek V4: plain JSON mode and no thinking, or the request is refused here.
    Http::fake(['api.deepseek.com/*' => fn ($r) => $r['response_format']['type'] !== 'json_object' || $r['thinking'] !== ['type' => 'disabled'] || ! isset($r['max_tokens'])
        ? Http::response(['error' => ['message' => 'Unsupported']], 400)
        : Http::response(['choices' => [['finish_reason' => 'stop', 'message' => ['content' => '{"ok":true}']]], 'usage' => ['prompt_tokens' => 11, 'completion_tokens' => 7]])]);
    $ask = fn (BlogGenerationRun $run) => app(\App\Domain\Content\Automation\Ai\AiGateway::class)->json($run, 'topics', 'system', 'prompt', ['type' => 'object', 'properties' => ['ok' => ['type' => 'boolean']], 'required' => ['ok'], 'additionalProperties' => false]);

    expect(BlogAutomationSettings::current()->modelName())->toBe('deepseek-flash');
    $run = BlogGenerationRun::query()->create(['kind' => 'discovery', 'status' => 'running', 'stage' => 'discover', 'provider' => 'openai', 'model' => 'gpt-6.2-sol']);
    expect($ask($run))->toBe(['ok' => true])->and($run->refresh()->model)->toBe('deepseek-flash');

    // A change in the site settings counts from the next call on, without a restart.
    $site->set('ai_model', 'deepseek-v4-pro');
    $site->set('openai_api_key', 'site-key-2', secret: true);
    $ask($run);
    expect(Http::recorded())->toHaveCount(2);
    $sent = Http::recorded()->map(fn ($pair) => [$pair[0]['model'], $pair[0]->header('Authorization')[0]])->unique()->values()->all();
    expect($sent)->toBe([['deepseek-flash', 'Bearer site-key-1'], ['deepseek-v4-pro', 'Bearer site-key-2']]);
});

it('speaks to every supported provider in its own format', function (string $provider, string $host, array $reply) {
    FakeBlogAi::install(['enabled' => false, 'provider' => $provider]);
    app(Settings::class)->set(config("blog.providers.{$provider}.setting"), 'test-key-123', secret: true);
    config(["blog.http.requests_per_minute.{$provider}" => 1000]);
    Http::fake([$host => Http::response($reply)]);
    $run = BlogGenerationRun::query()->create(['kind' => 'discovery', 'status' => 'running', 'stage' => 'discover', 'provider' => $provider, 'model' => config("blog.providers.{$provider}.default_model")]);
    $data = app(\App\Domain\Content\Automation\Ai\AiGateway::class)->json($run, 'topics', 'system', 'prompt', ['type' => 'object', 'properties' => ['ok' => ['type' => 'boolean']], 'required' => ['ok'], 'additionalProperties' => false]);
    expect($data)->toBe(['ok' => true])->and($run->refresh()->input_tokens)->toBe(11)->and($run->output_tokens)->toBe(7);
    Http::assertSent(fn ($r) => ! str_contains($r->url(), 'test-key-123') && str_contains(json_encode($r->headers()), 'test-key-123'));
})->with([
    'anthropic' => ['anthropic', 'api.anthropic.com/*', ['stop_reason' => 'end_turn', 'content' => [['type' => 'thinking', 'thinking' => ''], ['type' => 'text', 'text' => '{"ok":true}']], 'usage' => ['input_tokens' => 11, 'output_tokens' => 7]]],
    'gemini' => ['gemini', 'generativelanguage.googleapis.com/*', ['candidates' => [['finishReason' => 'STOP', 'content' => ['parts' => [['text' => '{"ok":true}']]]]], 'usageMetadata' => ['promptTokenCount' => 11, 'candidatesTokenCount' => 7]]],
]);
