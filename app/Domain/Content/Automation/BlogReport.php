<?php

namespace App\Domain\Content\Automation;

use App\Domain\Content\Automation\Ai\BudgetLedger;
use App\Domain\Content\Enums\BlogScheduleStatus;
use App\Domain\Content\Models\BlogAiUsage;
use App\Domain\Content\Models\BlogAutomationSettings;
use App\Domain\Content\Models\BlogGenerationRun;
use App\Domain\Content\Models\BlogGenerationSchedule;
use App\Domain\Content\Models\BlogPost;
use App\Domain\Content\Models\BlogTopic;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/** Read-only figures for the admin pages. */
class BlogReport
{
    /** @return array<string, int> */
    public function counts(): array
    {
        $posts = BlogPost::query()->toBase()->selectRaw("count(*) filter (where status = 'published') as published, count(*) filter (where status = 'scheduled') as scheduled,
            count(*) filter (where status in ('draft', 'review') and is_ai_generated) as ai_drafts, count(*) filter (where status = 'review') as review, coalesce(round(avg(seo_score) filter (where status = 'published')), 0) as seo")->first();
        $slots = BlogGenerationSchedule::query()->toBase()->selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status');

        return [
            'published' => (int) $posts->published, 'scheduled' => (int) $posts->scheduled, 'ai_drafts' => (int) $posts->ai_drafts, 'review' => (int) $posts->review, 'average_seo' => (int) $posts->seo,
            'generating' => (int) collect(BlogScheduleStatus::inProgress())->sum(fn ($s) => $slots[$s] ?? 0), 'planned' => (int) ($slots['planned'] ?? 0), 'failed' => (int) ($slots['failed'] ?? 0),
            'topics' => BlogTopic::query()->where('status', 'backlog')->count(),
        ];
    }

    /** @return array<string, mixed> */
    public function usage(BlogAutomationSettings $settings): array
    {
        $month = BudgetLedger::month($settings);
        $row = BlogAiUsage::query()->where('month', $month)->toBase()->selectRaw("coalesce(sum(input_tokens), 0) as input, coalesce(sum(output_tokens), 0) as output, count(*) filter (where status = 'settled') as calls,
            coalesce(sum(cost_micros) filter (where status = 'settled'), 0) as cost, coalesce(sum(cost_micros) filter (where status in ('reserved', 'unknown')), 0) as uncertain, count(*) filter (where not price_known and status = 'settled') as unpriced")->first();
        $end = now($settings->timezone)->endOfMonth()->utc();
        $planned = $settings->enabled ? BlogGenerationSchedule::query()->where('status', BlogScheduleStatus::Planned->value)->whereBetween('generate_at', [now(), $end])->count() : 0;
        $perArticle = $this->costPerArticle($settings);

        return [
            'month' => $month, 'input_tokens' => (int) $row->input, 'output_tokens' => (int) $row->output, 'calls' => (int) $row->calls,
            'cost' => $row->cost / 1_000_000, 'uncertain' => $row->uncertain / 1_000_000, 'unpriced_calls' => (int) $row->unpriced,
            'budget' => $settings->monthly_budget_micros === null ? null : $settings->monthly_budget_micros / 1_000_000,
            'per_article' => $perArticle['cost'], 'per_article_basis' => $perArticle['basis'],
            'expected_rest' => $perArticle['cost'] === null ? null : round($perArticle['cost'] * $planned, 2), 'planned_rest' => $planned,
        ];
    }

    /** @return array{cost: ?float, basis: 'measured'|'estimated'|'unknown'} */
    private function costPerArticle(BlogAutomationSettings $settings): array
    {
        $ids = BlogGenerationRun::query()->where(['kind' => 'article', 'status' => 'succeeded'])->latest('id')->limit(20)->pluck('blog_generation_schedule_id');
        if ($ids->isNotEmpty()) {
            $total = (int) BlogGenerationRun::query()->whereIn('blog_generation_schedule_id', $ids)->sum('cost_micros');
            if ($total > 0) {
                return ['cost' => round($total / $ids->unique()->count() / 1_000_000, 4), 'basis' => 'measured'];
            }
        }
        $price = BudgetLedger::textPrice($settings, $settings->provider, $settings->modelName());
        if ($price === null) {
            return ['cost' => null, 'basis' => 'unknown'];
        }
        // Outline, text, metadata and review, with one correction: the article is written about twice and read three times.
        $tokens = 1.5 * ($settings->min_words + $settings->max_words) / 2;
        $image = $settings->image_provider === 'none' ? 0 : (config('blog.providers')[$settings->image_provider]['image_models'][$settings->image_model]['reserve'] ?? 0);

        return ['cost' => round(((3 * $tokens + 8000) * $price['input'] + (2 * $tokens + 4000) * $price['output']) / 1_000_000 / 1_000_000 + $image / 1_000_000, 4), 'basis' => 'estimated'];
    }

    public function averageSeconds(): ?int
    {
        $average = BlogGenerationRun::query()->where(['kind' => 'article', 'status' => 'succeeded'])->whereNotNull('started_at')->latest('id')->limit(30)->get(['started_at', 'finished_at'])
            ->avg(fn (BlogGenerationRun $r) => $r->started_at->diffInSeconds($r->finished_at, true));

        return $average === null ? null : (int) $average;
    }

    /** First-party page views (visitors with admin rights and known bots are not counted). @return array<string, mixed> */
    public function traffic(): array
    {
        $from = now()->subDays(29)->toDateString();
        $days = DB::table('blog_post_daily_views')->where('date', '>=', $from)->selectRaw('date, sum(views) as views')->groupBy('date')->pluck('views', 'date');
        $top = DB::table('blog_post_daily_views as v')->join('blog_posts as p', 'p.id', '=', 'v.blog_post_id')->whereNull('p.deleted_at')->where('v.date', '>=', $from)
            ->selectRaw('p.id, p.title, p.slug, p.seo_score, sum(v.views) as views')->groupBy('p.id', 'p.title', 'p.slug', 'p.seo_score')->orderByDesc('views')->limit(5)->get();

        return [
            'days' => collect(range(29, 0))->map(fn (int $i) => ['date' => $d = now()->subDays($i)->toDateString(), 'views' => (int) ($days[$d] ?? 0)])->all(),
            'total' => (int) $days->sum(), 'top' => $top->map(fn ($p) => ['id' => $p->id, 'title' => $p->title, 'slug' => $p->slug, 'seo_score' => (int) $p->seo_score, 'views' => (int) $p->views])->all(),
        ];
    }

    /** @return list<array<string, mixed>> the next publications, written or still to be written */
    public function upcoming(int $limit = 8): array
    {
        $posts = BlogPost::query()->where('status', 'scheduled')->whereNotNull('published_at')->orderBy('published_at')->limit($limit)->get(['id', 'title', 'published_at'])
            ->map(fn (BlogPost $p) => ['key' => "post-{$p->id}", 'title' => $p->title, 'at' => $p->published_at->toIso8601String(), 'status' => 'scheduled', 'post_id' => $p->id]);
        $slots = BlogGenerationSchedule::query()->with('topic:id,title')->whereIn('status', ['planned', ...BlogScheduleStatus::inProgress()])->where('publish_at', '>', now())->orderBy('publish_at')->limit($limit)->get()
            ->map(fn (BlogGenerationSchedule $s) => ['key' => "slot-{$s->id}", 'title' => $s->topic?->title, 'at' => $s->publish_at->toIso8601String(), 'status' => $s->status->value, 'post_id' => null]);

        return $posts->concat($slots)->sortBy('at')->take($limit)->values()->all();
    }

    /** @return list<array<string, mixed>> */
    public function runs(Builder $query, int $limit = 20): array
    {
        return $query->with(['schedule.topic:id,title', 'post:id,title'])->latest('id')->limit($limit)->get()->map($this->run(...))->all();
    }

    /** @return array<string, mixed> */
    public function run(BlogGenerationRun $r): array
    {
        return [
            'id' => $r->id, 'kind' => $r->kind, 'status' => $r->status, 'stage' => $r->stage, 'attempt' => $r->attempt, 'provider' => $r->provider, 'model' => $r->model,
            'title' => $r->post?->title ?? $r->schedule?->topic?->title ?? (['discovery' => 'Topic search', 'forum' => 'Forum thread'][$r->kind] ?? 'Article'), 'post_id' => $r->post?->id, 'schedule_id' => $r->blog_generation_schedule_id,
            'can_retry' => $r->status === 'failed' && $r->kind === 'article' && $r->schedule?->status === BlogScheduleStatus::Failed,
            'input_tokens' => $r->input_tokens, 'output_tokens' => $r->output_tokens, 'cost' => $r->cost_micros / 1_000_000, 'error_code' => $r->error_code, 'error_message' => $r->error_message,
            'recoveries' => $r->recoveries, 'next_attempt_at' => $r->next_attempt_at?->toIso8601String(), 'created_at' => $r->created_at?->toIso8601String(), 'started_at' => $r->started_at?->toIso8601String(), 'finished_at' => $r->finished_at?->toIso8601String(),
        ];
    }
}
