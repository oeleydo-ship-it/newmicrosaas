<?php

namespace App\Http\Controllers\Admin;

use App\Domain\Content\Automation\GenerationRuns;
use App\Domain\Content\Automation\SlotPlanner;
use App\Domain\Content\Automation\TopicBacklog;
use App\Domain\Content\Enums\BlogScheduleStatus;
use App\Domain\Content\Models\BlogAutomationSettings;
use App\Domain\Content\Models\BlogGenerationLog;
use App\Domain\Content\Models\BlogGenerationSchedule;
use App\Domain\Content\Models\BlogPost;
use App\Domain\Content\Models\BlogTopic;
use App\Http\Controllers\Controller;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** The editorial calendar and everything that can be done to one of its entries. Times are in the automation timezone. */
class BlogCalendarController extends Controller
{
    public function __construct(private readonly GenerationRuns $runs, private readonly TopicBacklog $topics) {}

    public function index(Request $request): Response
    {
        $settings = BlogAutomationSettings::current();
        $month = (string) $request->query('month');
        $start = preg_match('/^20\d{2}-(0[1-9]|1[0-2])$/', $month) ? CarbonImmutable::createFromFormat('!Y-m', $month, $settings->timezone) : CarbonImmutable::now($settings->timezone)->startOfMonth();
        // Whole weeks, Monday first.
        $from = $start->startOfWeek();
        $to = $start->endOfMonth()->endOfWeek();
        $local = fn ($at) => $at?->copy()->setTimezone($settings->timezone)->format('Y-m-d\TH:i');

        $slots = BlogGenerationSchedule::query()->with(['topic:id,title,primary_keyword', 'post:id,title,slug,status,published_at,generation_schedule_id'])
            ->whereBetween(DB::raw('coalesce(publish_at, generate_at)'), [$from->utc(), $to->utc()])->orderBy('publish_at')->limit(600)->get()
            ->map(fn (BlogGenerationSchedule $s) => [
                'id' => $s->id, 'kind' => 'slot', 'origin' => $s->origin, 'status' => $s->status->value, 'title' => $s->post?->title ?? $s->topic?->title, 'keyword' => $s->topic?->primary_keyword, 'topic_id' => $s->topic?->id,
                'post_id' => $s->post?->id, 'slug' => $s->post?->status === 'published' ? $s->post->slug : null, 'generate_at' => $local($s->generate_at), 'publish_at' => $local($s->publish_at), 'at' => $local($s->publish_at ?? $s->generate_at),
                'message' => $s->error_message, 'catch_up' => $s->is_catch_up, 'format' => $s->option('format'), 'mode' => $s->option('mode'),
            ]);
        // Articles written by hand belong in the calendar too.
        $posts = BlogPost::query()->whereNull('generation_schedule_id')->whereIn('status', ['scheduled', 'published'])->whereBetween('published_at', [$from->utc(), $to->utc()])->limit(300)->get(['id', 'title', 'slug', 'status', 'published_at'])
            ->map(fn (BlogPost $p) => ['id' => $p->id, 'kind' => 'post', 'origin' => 'editor', 'status' => $p->status, 'title' => $p->title, 'post_id' => $p->id, 'slug' => $p->status === 'published' ? $p->slug : null, 'at' => $local($p->published_at), 'publish_at' => $local($p->published_at)]);

        return Inertia::render('Admin/Blog/Calendar', [
            'month' => $start->format('Y-m'), 'from' => $from->toDateString(), 'to' => $to->toDateString(), 'today' => CarbonImmutable::now($settings->timezone)->toDateString(), 'timezone' => $settings->timezone,
            'entries' => $slots->concat($posts)->sortBy('at')->values(),
            'statuses' => collect(BlogScheduleStatus::cases())->map(fn ($s) => ['value' => $s->value, 'label' => $s->label()]),
            'automation' => ['enabled' => $settings->enabled, 'can_manage' => $request->user()->hasAnyRole(['super_admin'])],
            'backlog' => BlogTopic::query()->where('status', 'backlog')->orderByDesc('priority')->limit(100)->get(['id', 'title']),
        ]);
    }

    /** One article or many: a topic per line, or a number of articles from the backlog. */
    public function generate(Request $request, SlotPlanner $planner): RedirectResponse
    {
        $data = $request->validate([
            'topics' => ['nullable', 'string', 'max:10000'], 'count' => ['nullable', 'integer', 'between:1,20'], 'topic_ids' => ['nullable', 'array', 'max:20'], 'topic_ids.*' => ['integer'],
            'primary_keyword' => ['nullable', 'string', 'max:120'], 'angle' => ['nullable', 'string', 'max:1000'], 'category' => ['nullable', 'string', 'max:80'],
            'format' => ['nullable', Rule::in(BlogTopic::FORMATS)], 'writing_style' => ['nullable', 'string', 'max:500'], 'mode' => ['nullable', Rule::in(BlogAutomationSettings::MODES)],
            'min_words' => ['nullable', 'integer', 'between:300,4000'], 'max_words' => ['nullable', 'integer', 'max:5000', 'gte:min_words'],
            'generate_at' => ['nullable', 'date_format:Y-m-d\TH:i'], 'publish_at' => ['nullable', 'date_format:Y-m-d\TH:i'],
        ]);
        $settings = BlogAutomationSettings::current();
        $titles = array_values(array_unique(array_filter(array_map('trim', preg_split('/\r?\n/', (string) ($data['topics'] ?? '')) ?: []))));
        if (count($titles) > 20) {
            throw ValidationException::withMessages(['topics' => 'At most 20 topics at a time.']);
        }
        $generateAt = $this->time($data['generate_at'] ?? null, $settings) ?? CarbonImmutable::now();
        $publishAt = $this->time($data['publish_at'] ?? null, $settings);
        $options = array_filter(array_intersect_key($data, array_flip(['category', 'format', 'writing_style', 'mode', 'min_words', 'max_words'])), fn ($v) => $v !== null && $v !== '');

        $created = $skipped = [];
        DB::transaction(function () use ($request, $data, $titles, $settings, $planner, $generateAt, $publishAt, $options, &$created, &$skipped) {
            $picked = [];
            foreach ($titles as $title) {
                $topic = $this->topics->add(['title' => $title, 'priority' => 100, 'relevance' => 80, 'format' => $data['format'] ?? null, 'category' => $data['category'] ?? null, 'angle' => $data['angle'] ?? null]
                    + (count($titles) === 1 ? ['primary_keyword' => $data['primary_keyword'] ?? null] : []), 'manual', $request->user());
                $topic ? $picked[] = $topic : $skipped[] = $title;
            }
            array_push($picked, ...BlogTopic::query()->where('status', 'backlog')->whereKey($data['topic_ids'] ?? [])->lockForUpdate()->get());
            if ($titles === [] && empty($data['topic_ids'])) {
                $picked = array_fill(0, $data['count'] ?? 1, null); // chosen from the backlog when each one starts
            }
            $total = count($picked);
            foreach ($picked as $i => $topic) {
                $topic?->update(['status' => 'in_use']);
                $created[] = BlogGenerationSchedule::query()->create([
                    'slot_key' => 'manual:'.Str::ulid(), 'origin' => $total > 1 ? 'bulk' : 'manual', 'status' => BlogScheduleStatus::Planned, 'blog_topic_id' => $topic?->id, 'generate_at' => $generateAt,
                    // Several articles never share a publication time: each takes the next free one.
                    'publish_at' => $i === 0 && $publishAt ? $publishAt : (($options['mode'] ?? $settings->mode) === BlogAutomationSettings::SCHEDULED ? $planner->nextPublishTime($settings) : null),
                    'timezone' => $settings->timezone, 'options' => $options, 'is_customized' => true, 'requested_by' => $request->user()->id,
                ]);
            }
        });
        if ($created === []) {
            throw ValidationException::withMessages(['topics' => 'These topics are already planned or written: '.Str::limit(implode('; ', $skipped), 200)]);
        }
        $waiting = $this->startNow($created, $generateAt);

        return redirect()->route('admin.blog.automation')->with('toast', BlogAutomationController::toast(
            count($created).' '.Str::plural('article', count($created)).($generateAt->isFuture() ? ' planned.' : ' queued.').($waiting ? ' '.$waiting : '').($skipped === [] ? '' : ' Skipped as duplicates: '.count($skipped).'.')));
    }

    /** @param list<BlogGenerationSchedule> $entries @return string|null why the first one could not start yet */
    private function startNow(array $entries, CarbonImmutable $at): ?string
    {
        if ($at->isFuture()) {
            return null;
        }
        foreach ($entries as $entry) {
            $result = $this->runs->start($entry);
            if ($result !== GenerationRuns::STARTED) {
                $entry->update(['error_code' => $result, 'error_message' => GenerationRuns::REASONS[$result]]);
                if ($result === 'no_topic') {
                    $this->runs->startDiscovery();
                }

                // "busy" is the normal case for the second article of a batch.
                return $result === 'busy' ? 'They are written one after the other.' : GenerationRuns::REASONS[$result];
            }
        }

        return null;
    }

    public function update(Request $request, BlogGenerationSchedule $schedule): RedirectResponse
    {
        $data = $request->validate([
            'generate_at' => ['nullable', 'date_format:Y-m-d\TH:i'], 'publish_at' => ['nullable', 'date_format:Y-m-d\TH:i'], 'topic_id' => ['nullable', 'integer', 'exists:blog_topics,id'],
            'title' => ['nullable', 'string', 'max:240'], 'keyword' => ['nullable', 'string', 'max:120'], 'format' => ['nullable', Rule::in(BlogTopic::FORMATS)], 'mode' => ['nullable', Rule::in(BlogAutomationSettings::MODES)],
        ]);
        $settings = BlogAutomationSettings::current();
        $publishAt = $this->time($data['publish_at'] ?? null, $settings);

        DB::transaction(function () use ($schedule, $data, $settings, $publishAt) {
            $entry = BlogGenerationSchedule::query()->lockForUpdate()->findOrFail($schedule->id);
            if ($entry->status === BlogScheduleStatus::Scheduled) {
                $post = $entry->post()->lockForUpdate()->first();
                if ($publishAt === null || $post?->status !== 'scheduled') {
                    throw ValidationException::withMessages(['publish_at' => 'Choose a new publication time.']);
                }
                $post->update(['published_at' => $publishAt]); // the calendar entry follows the post

                return;
            }
            if ($entry->status !== BlogScheduleStatus::Planned) {
                throw ValidationException::withMessages(['generate_at' => 'Only planned and scheduled entries can be changed.']);
            }
            $generateAt = $this->time($data['generate_at'] ?? null, $settings) ?? CarbonImmutable::instance($entry->generate_at);
            if ($publishAt !== null && $publishAt->lt($generateAt)) {
                throw ValidationException::withMessages(['publish_at' => 'The publication must be after the generation.']);
            }
            $this->changeTopic($entry, $data);
            $entry->fill([
                'generate_at' => $generateAt, 'publish_at' => $publishAt ?? $entry->publish_at, 'is_customized' => true, 'due_seen_at' => null, 'error_code' => null, 'error_message' => null,
                'options' => array_filter(['format' => $data['format'] ?? null, 'mode' => $data['mode'] ?? null] + ($entry->options ?? [])),
            ])->save();
        });
        BlogGenerationLog::write('rescheduled', 'Changed in the calendar.', schedule: $schedule, context: ['user_id' => $request->user()->id]);

        return back()->with('toast', BlogAutomationController::toast('Calendar entry updated.'));
    }

    private function changeTopic(BlogGenerationSchedule $entry, array $data): void
    {
        $current = $entry->topic;
        $title = trim((string) ($data['title'] ?? ''));
        if (! empty($data['topic_id']) && (int) $data['topic_id'] !== $current?->id) {
            $new = BlogTopic::query()->where('status', 'backlog')->lockForUpdate()->find($data['topic_id']) ?? throw ValidationException::withMessages(['topic_id' => 'This topic is no longer in the backlog.']);
        } elseif ($title !== '' && $title !== $current?->title) {
            $new = $this->topics->add(['title' => $title, 'primary_keyword' => $data['keyword'] ?? null, 'priority' => 100, 'relevance' => 80], 'manual', request()->user())
                ?? throw ValidationException::withMessages(['title' => 'This topic, or a very similar one, is already planned or written.']);
        } else {
            if ($current && filled($data['keyword'] ?? null)) {
                $current->update(['primary_keyword' => trim($data['keyword'])]);
            }

            return;
        }
        $current?->update(['status' => 'backlog']);
        $new->update(['status' => 'in_use']);
        $entry->blog_topic_id = $new->id;
    }

    /** Generate now, or try a failed one again. */
    public function start(BlogGenerationSchedule $schedule): RedirectResponse
    {
        $result = $this->runs->start($schedule);
        if ($result === 'no_topic') {
            $this->runs->startDiscovery();
            $schedule->update(['status' => BlogScheduleStatus::Planned, 'generate_at' => now(), 'is_customized' => true, 'origin' => 'manual']); // starts by itself once topics are found
        }

        return back()->with('toast', $result === GenerationRuns::STARTED ? BlogAutomationController::toast('Generation started.') : BlogAutomationController::toast(GenerationRuns::REASONS[$result], 'error'));
    }

    public function cancel(BlogGenerationSchedule $schedule): RedirectResponse
    {
        $post = $schedule->post;
        if ($schedule->status === BlogScheduleStatus::Scheduled && $post?->status === 'scheduled') {
            $post->update(['status' => 'review', 'published_at' => null]);

            return back()->with('toast', BlogAutomationController::toast('Publication cancelled. The article is in the review queue.'));
        }

        return back()->with('toast', $this->runs->cancel($schedule) ? BlogAutomationController::toast('Entry cancelled.') : BlogAutomationController::toast('This entry can no longer be cancelled.', 'error'));
    }

    private function time(?string $local, BlogAutomationSettings $settings): ?CarbonImmutable
    {
        return $local === null || $local === '' ? null : CarbonImmutable::createFromFormat('Y-m-d\TH:i', $local, $settings->timezone)->startOfMinute()->utc();
    }
}
