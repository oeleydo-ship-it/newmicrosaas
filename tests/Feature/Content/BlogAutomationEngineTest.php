<?php

use App\Domain\Content\Automation\AutomationEngine;
use App\Domain\Content\Automation\GenerationRuns;
use App\Domain\Content\Automation\TopicBacklog;
use App\Domain\Content\Automation\WorkerProbe;
use App\Domain\Content\Enums\BlogScheduleStatus as S;
use App\Domain\Content\Jobs\GenerateBlogArticleJob;
use App\Domain\Content\Jobs\PublishBlogArticleJob;
use App\Domain\Content\Models\BlogAiUsage;
use App\Domain\Content\Models\BlogAutomationSettings;
use App\Domain\Content\Models\BlogGenerationLog;
use App\Domain\Content\Models\BlogGenerationRun;
use App\Domain\Content\Models\BlogGenerationSchedule;
use App\Domain\Content\Models\BlogPost;
use App\Domain\Content\Models\BlogTopic;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\Support\FakeBlogAi;

beforeEach(fn () => Storage::fake('local'));

function blogTick(): void
{
    app(AutomationEngine::class)->tick();
    expect(BlogGenerationLog::query()->where('event', 'tick_error')->pluck('context')->all())->toBe([]);
}

/** Real queue semantics: jobs are stored, claimed, released and retried by a worker. */
function blogDatabaseQueue(): void
{
    config(['blog.queue.connection' => 'database']);
}

function blogWork(): void
{
    Artisan::call('queue:work', ['connection' => 'database', '--queue' => implode(',', WorkerProbe::queues()), '--stop-when-empty' => true, '--sleep' => 0]);
}

function blogTopics(int $count): void
{
    foreach (array_slice(['Invoice reminders for freelancers', 'Choosing helpdesk software', 'Landing page copy that converts', 'Customer onboarding checklists', 'Uptime monitoring basics'], 0, $count) as $title) {
        expect(app(TopicBacklog::class)->add(['title' => $title, 'primary_keyword' => mb_strtolower(implode(' ', array_slice(explode(' ', $title), 0, 2)))], 'manual'))->not->toBeNull();
    }
}

function blogEntry(array $over = []): BlogGenerationSchedule
{
    return BlogGenerationSchedule::query()->create($over + ['slot_key' => 'manual:'.uniqid(), 'origin' => 'manual', 'status' => S::Planned, 'generate_at' => now(), 'timezone' => 'UTC', 'options' => []])->refresh();
}

it('runs a whole day by itself: two articles written at 02:00 and published at 09:00 and 17:00 in Dubai', function () {
    $this->travelTo('2026-12-20 12:00:00');
    $ai = FakeBlogAi::install(['articles_per_period' => 2, 'generation_time' => '02:00', 'publish_times' => ['09:00', '17:00'], 'timezone' => 'Asia/Dubai', 'min_words' => 1500, 'max_words' => 2000]);

    // No admin, no topics, no browser: only the scheduler's command.
    Artisan::call('blog:tick');
    expect(BlogTopic::query()->where('status', 'backlog')->count())->toBeGreaterThanOrEqual(10)->and(BlogPost::query()->count())->toBe(0);

    // 02:00 in Dubai is 22:00 UTC on the day before.
    $this->travelTo('2026-12-20 21:59:00');
    blogTick();
    expect(BlogPost::query()->count())->toBe(0);
    $this->travelTo('2026-12-20 22:00:30');
    blogTick();

    $posts = BlogPost::query()->orderBy('published_at')->get();
    expect($posts)->toHaveCount(2)
        ->and($posts->pluck('status')->all())->toBe(['scheduled', 'scheduled'])
        ->and($posts->map(fn ($p) => $p->published_at->format('Y-m-d H:i'))->all())->toBe(['2026-12-21 05:00', '2026-12-21 13:00']);
    foreach ($posts as $post) {
        expect($post->validation['passed'])->toBeTrue()->and($post->is_ai_generated)->toBeTrue()->and($post->meta_title)->not->toBeEmpty()->and($post->meta_description)->not->toBeEmpty()
            ->and($post->category)->toBe('Guides')->and($post->tags)->not->toBeEmpty()->and($post->faq_schema)->toHaveCount(2)->and(str_word_count(strip_tags($post->content)))->toBeGreaterThan(1500)
            ->and($post->content)->toContain('<h2>')->toContain('href="/discover"');
    }
    $this->get('/blog/'.$posts[0]->slug)->assertNotFound();

    $this->travelTo('2026-12-21 05:00:20');
    blogTick();
    expect(BlogPost::query()->published()->pluck('id')->all())->toBe([$posts[0]->id]);
    $this->get('/blog/'.$posts[0]->slug)->assertOk();
    $this->travelTo('2026-12-21 13:00:20');
    blogTick();
    expect(BlogPost::query()->published()->count())->toBe(2)->and(BlogGenerationSchedule::query()->where('status', S::Published->value)->count())->toBe(2);
    expect(Storage::disk('local')->get('sitemaps/blog-1.xml'))->toContain($posts[0]->slug)->toContain($posts[1]->slug);

    // And the next day, still by itself.
    $this->travelTo('2026-12-21 22:00:30');
    blogTick();
    expect(BlogPost::query()->count())->toBe(4)->and($ai->count('outline'))->toBe(4);
});

it('never creates the same slot, run or article twice', function () {
    $this->travelTo('2026-12-20 01:59:00');
    $ai = FakeBlogAi::install();
    blogTopics(3);
    blogTick();
    $slots = BlogGenerationSchedule::query()->count();
    blogTick();
    expect(BlogGenerationSchedule::query()->count())->toBe($slots)->toBe(15);

    $this->travelTo('2026-12-20 02:00:10');
    blogTick();
    blogTick();
    expect(BlogPost::query()->count())->toBe(1);

    // The queue delivers an old job again: nothing happens and nothing is paid for.
    $run = BlogGenerationRun::query()->where('kind', 'article')->sole();
    $calls = count($ai->calls);
    GenerateBlogArticleJob::dispatch($run->id);
    $post = BlogPost::query()->sole();
    $post->update(['published_at' => now()]);
    PublishBlogArticleJob::dispatch($post->id);
    PublishBlogArticleJob::dispatch($post->id);
    expect(count($ai->calls))->toBe($calls)->and(BlogPost::query()->count())->toBe(1)->and(BlogGenerationLog::query()->where('event', 'published')->count())->toBe(1);

    // The database is the last line of defence.
    $entry = blogEntry();
    $entry->runs()->create(['kind' => 'article', 'status' => 'queued']);
    expect(fn () => DB::transaction(fn () => $entry->runs()->create(['kind' => 'article', 'status' => 'running'])))->toThrow(UniqueConstraintViolationException::class);
});

it('starts no more articles at once than allowed, and none twice', function () {
    $this->travelTo('2026-12-20 10:00:00');
    FakeBlogAi::install(['enabled' => false, 'max_concurrent' => 2]);
    Bus::fake();
    blogTopics(4);
    $entries = [blogEntry(), blogEntry(), blogEntry()];
    $runs = app(GenerationRuns::class);

    expect($runs->start($entries[0]))->toBe('started')->and($runs->start($entries[0]))->toBe('unavailable')->and($runs->start($entries[1]))->toBe('started')->and($runs->start($entries[2]))->toBe('busy');
    expect(BlogGenerationRun::query()->active()->count())->toBe(2)->and(BlogTopic::query()->where('status', 'in_use')->count())->toBe(2);
    Bus::assertDispatchedTimes(GenerateBlogArticleJob::class, 2);

    // A worker holding the run keeps a second delivery out.
    $run = BlogGenerationRun::query()->oldest('id')->first();
    $lock = cache()->lock('blog:run:'.$run->id, 60);
    $lock->get();
    $job = (new GenerateBlogArticleJob($run->id))->withFakeQueueInteractions();
    $job->handle($runs);
    $job->assertReleased(30);
    expect($run->refresh()->status)->toBe('queued');

    // A slow tick is not overtaken by the next one.
    cache()->lock('blog:tick', 60)->get();
    expect(app(AutomationEngine::class)->tick())->toBeFalse();
});

it('retries a temporary provider failure with growing waits and continues where it stopped', function () {
    $this->travelTo('2026-12-20 10:00:00');
    $ai = FakeBlogAi::install(['enabled' => false]);
    blogDatabaseQueue();
    blogTopics(1);
    $ai->override['write'] = fn (array $body, int $n) => match (true) {
        $n === 2 => FakeBlogAi::error(503), $n === 3 => FakeBlogAi::error(429, headers: ['Retry-After' => '500']), default => null,
    };
    blogEntry();
    blogTick();
    blogWork();

    $run = BlogGenerationRun::query()->sole();
    expect($run->status)->toBe('running')->and($run->error_code)->toBe('unavailable')->and($run->next_attempt_at->toDateTimeString())->toBe('2026-12-20 10:01:00')->and($run->state['parts'])->toHaveCount(1);
    blogWork();
    expect($ai->count('write'))->toBe(2); // not before its time

    $this->travelTo('2026-12-20 10:01:05');
    blogWork();
    expect($run->refresh()->error_code)->toBe('rate_limited')->and($run->next_attempt_at->toDateTimeString())->toBe('2026-12-20 10:09:25'); // the provider's Retry-After wins
    $this->travelTo('2026-12-20 10:09:30');
    blogWork();
    expect($run->refresh()->status)->toBe('succeeded')->and($ai->count('outline'))->toBe(1)->and(BlogPost::query()->sole()->status)->toBe('scheduled');
    // Failed calls cost nothing.
    expect(BlogAiUsage::query()->where('status', 'released')->count())->toBe(2)->and((int) BlogAiUsage::query()->where('status', 'released')->sum('cost_micros'))->toBe(0);
});

it('gives up after the configured attempts, starts a new run later, and stops at a refused key', function () {
    $this->travelTo('2026-12-20 10:00:00');
    $ai = FakeBlogAi::install(['enabled' => false]);
    blogDatabaseQueue();
    blogTopics(2);
    $down = true;
    $ai->override['seo'] = function () use (&$down) { return $down ? FakeBlogAi::error(500) : null; };
    $entry = blogEntry();
    blogTick();
    foreach (range(1, 6) as $i) {
        blogWork();
        $this->travel(61)->minutes();
    }
    $entry->refresh();
    expect($ai->count('seo'))->toBe(5)->and($entry->status)->toBe(S::Failed)->and($entry->error_retryable)->toBeTrue()->and($entry->error_message)->toContain('temporarily unavailable');
    expect(DB::table('failed_jobs')->count())->toBe(1);

    $down = false;
    blogTick();
    blogWork();
    expect($entry->refresh()->status)->toBe(S::Scheduled)->and($entry->runs_count)->toBe(2)->and($ai->count('outline'))->toBe(1)->and(BlogPost::query()->count())->toBe(1);

    // Waiting does not help against a wrong key: one call, no automatic retry, no key in the message.
    $ai->override['outline'] = fn () => FakeBlogAi::error(401);
    $second = blogEntry();
    blogTick();
    blogWork();
    $this->travel(2)->hours();
    blogTick();
    blogWork();
    expect($second->refresh()->status)->toBe(S::Failed)->and($second->error_code)->toBe('auth')->and($second->error_message)->not->toContain('sk-test')->and($ai->count('outline'))->toBe(2);
});

it('continues after a worker died in the middle of an article', function () {
    $this->travelTo('2026-12-20 10:00:00');
    $ai = FakeBlogAi::install(['enabled' => false]);
    blogDatabaseQueue();
    blogTopics(1);
    $entry = blogEntry();
    blogTick();
    // The server restarts while the second part is being written: the job is gone, the run still says "running".
    $ai->override['write'] = fn (array $body, int $n) => $n === 2 ? FakeBlogAi::error(503) : null;
    blogWork();
    DB::table('jobs')->delete();
    BlogGenerationRun::query()->update(['next_attempt_at' => null]);

    $this->travel(10)->minutes();
    blogTick();
    expect(DB::table('jobs')->count())->toBe(0); // maybe only slow
    $this->travel(16)->minutes();
    blogTick();
    blogWork();
    $run = BlogGenerationRun::query()->sole();
    expect($run->status)->toBe('succeeded')->and($run->recoveries)->toBe(1)->and($ai->count('outline'))->toBe(1)->and($entry->refresh()->status)->toBe(S::Scheduled);
});

it('leaves queued work alone while no worker is running, and gives up on a run that keeps killing its worker', function () {
    $this->travelTo('2026-12-20 10:00:00');
    FakeBlogAi::install(['enabled' => false]);
    Bus::fake();
    blogTopics(1);
    $entry = blogEntry();
    app(GenerationRuns::class)->start($entry);
    $this->mock(WorkerProbe::class, fn ($m) => $m->shouldReceive('check')->andReturn(['status' => 'stopped', 'missing' => ['blog-generation']]));
    $this->travel(5)->hours();
    blogTick();
    expect(BlogGenerationRun::query()->sole()->recoveries)->toBe(0);

    $this->mock(WorkerProbe::class, fn ($m) => $m->shouldReceive('check')->andReturn(['status' => 'running', 'missing' => []]));
    foreach (range(1, 4) as $i) {
        blogTick();
        $this->travel(26)->minutes();
    }
    expect($entry->refresh()->status)->toBe(S::Failed)->and($entry->error_code)->toBe('worker_lost');
});

it('catches up after downtime within the limits and spaces the late publications', function () {
    $this->travelTo('2026-12-18 12:00:00');
    FakeBlogAi::install(['articles_per_period' => 2, 'publish_times' => ['09:00', '17:00'], 'catch_up_max_articles' => 2, 'catch_up_max_age_hours' => 48]);
    blogTopics(5);
    blogTick();

    // Down for two and a half days: six slots passed (19th, 20th, 21st at 02:00).
    $this->travelTo('2026-12-21 18:30:00');
    blogTick();
    blogTick();
    $auto = BlogGenerationSchedule::query()->where('generate_at', '<=', now())->get();
    expect($auto)->toHaveCount(6)->and($auto->where('status', S::Missed))->toHaveCount(4)->and($auto->where('is_catch_up', true)->pluck('slot_key')->sort()->values()->all())->toBe(['auto:2026-12-21:1', 'auto:2026-12-21:2']);
    $posts = BlogPost::query()->orderBy('published_at')->get();
    expect($posts)->toHaveCount(2)->and($posts[0]->published_at->format('H:i'))->toBe('18:30')->and($posts[1]->published_at->format('H:i'))->toBe('19:30');

    // Nothing is caught up twice.
    $this->travelTo('2026-12-21 20:00:00');
    blogTick();
    expect(BlogPost::query()->count())->toBe(2)->and(BlogPost::query()->published()->count())->toBe(2);
});

it('spaces articles that became overdue while the server was down, but not hand-written ones', function () {
    $this->travelTo('2026-12-21 12:00:00');
    FakeBlogAi::install(['enabled' => false]);
    $make = fn (string $title, ?int $entry) => BlogPost::query()->create(['title' => $title, 'slug' => str($title)->slug(), 'content' => '<p>x</p>', 'status' => 'scheduled', 'published_at' => now()->subHours(3), 'generation_schedule_id' => $entry]);
    $ai = [$make('First robot', blogEntry(['status' => S::Scheduled])->id), $make('Second robot', blogEntry(['status' => S::Scheduled])->id), $make('Third robot', blogEntry(['status' => S::Scheduled])->id)];
    $human = [$make('Human one', null), $make('Human two', null)];
    blogTick();
    expect(array_map(fn ($p) => $p->refresh()->status, [...$ai, ...$human]))->toBe(['published', 'scheduled', 'scheduled', 'published', 'published'])
        ->and($ai[1]->published_at->format('H:i'))->toBe('13:00')->and($ai[2]->published_at->format('H:i'))->toBe('14:00');
});

it('does not fill in the past when it is switched on, and skips what was due while paused', function () {
    $this->travelTo('2026-12-20 12:00:00');
    FakeBlogAi::install();
    blogTopics(3);
    blogTick();
    expect(BlogGenerationSchedule::query()->min('generate_at'))->toStartWith('2026-12-21 02:00');
    BlogAutomationSettings::current()->update(['enabled' => false]);
    $this->travelTo('2026-12-21 02:01:00');
    blogTick();
    BlogAutomationSettings::current()->update(['enabled' => true]);
    blogTick();
    expect(BlogPost::query()->count())->toBe(0)->and(BlogGenerationSchedule::query()->where('slot_key', 'auto:2026-12-21:1')->value('status'))->toBe(S::Missed);
});
