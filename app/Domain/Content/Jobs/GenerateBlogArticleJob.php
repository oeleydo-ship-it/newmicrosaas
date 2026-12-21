<?php

namespace App\Domain\Content\Jobs;

use App\Domain\Content\Automation\Ai\AiException;
use App\Domain\Content\Automation\ArticleBrief;
use App\Domain\Content\Automation\ArticleHtml;
use App\Domain\Content\Automation\ArticleWriter;
use App\Domain\Content\Automation\BlogSlug;
use App\Domain\Content\Automation\InternalLinks;
use App\Domain\Content\Automation\TextSimilarity;
use App\Domain\Content\Enums\BlogScheduleStatus;
use App\Domain\Content\Models\BlogAutomationSettings;
use App\Domain\Content\Models\BlogGenerationLog;
use App\Domain\Content\Models\BlogGenerationRun;
use App\Domain\Content\Models\BlogGenerationSchedule;
use App\Domain\Content\Models\BlogPost;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Outline, then the text part by part, saved after every AI call. Ends with a draft post. */
class GenerateBlogArticleJob extends BlogPipelineJob
{
    public const STAGE = 'generate';

    /** After this many seconds the rest continues in a fresh job, well before the timeout. */
    private const SLICE = 300;

    protected function work(BlogGenerationRun $run): ?string
    {
        $started = time();
        $schedule = $this->schedule($run, BlogScheduleStatus::Generating);
        $brief = ArticleBrief::for(BlogAutomationSettings::current(), $schedule);
        $writer = app(ArticleWriter::class);

        if (! isset($run->state['plan'])) {
            $run->remember(['plan' => $this->plan($run, $brief, $writer)]);
            BlogGenerationLog::write('outline', 'Outline ready: '.$run->state['plan']['title'], $run);
        }
        $plan = $run->state['plan'];

        // Sections are grouped so that one call writes at most PART_WORDS words.
        $perSection = (int) ceil($brief->targetWords() / (count($plan['outline']) + 0.6));
        $groups = array_chunk($plan['outline'], max(1, intdiv(ArticleWriter::PART_WORDS, max(1, $perSection))));
        $links = null;
        for ($i = count($run->state['parts'] ?? []); $i < count($groups); $i++) {
            if (time() - $started > self::SLICE) {
                return self::STAGE;
            }
            $links ??= app(InternalLinks::class)->candidates($plan['title'].' '.$plan['primary_keyword'].' '.$brief->topic);
            $parts = $run->state['parts'] ?? [];
            $words = $perSection * count($groups[$i]) + ($i === 0 ? (int) ($perSection * 0.6) : 0);
            $parts[] = $writer->part($run, $brief, $plan, $groups[$i], $i === 0, $i === count($groups) - 1, $words, Str::substr((string) end($parts), -1200), $links);
            $run->remember(['parts' => $parts]);
            BlogGenerationLog::write('text', 'Part '.($i + 1).' of '.count($groups).' written.', $run);
        }

        $html = ArticleHtml::fromMarkdown(implode("\n\n", $run->state['parts']));
        while (($missing = $brief->minWords - ArticleHtml::words($html)) > 0 && ($run->state['expanded'] ?? 0) < 2) {
            if (time() - $started > self::SLICE) {
                return self::STAGE;
            }
            $more = $writer->expand($run, $brief, $plan, $html, $missing + 150);
            $parts = $run->state['parts'];
            $last = array_pop($parts);
            // Before the concluding section, which is the last "## " of the last part.
            $cut = strrpos("\n".$last, "\n## ");
            array_push($parts, ...($cut === false || $cut === 0 ? [$more, $last] : [substr($last, 0, $cut), $more, substr($last, $cut)]));
            $run->remember(['parts' => array_values(array_filter($parts, fn ($p) => trim($p) !== '')), 'expanded' => ($run->state['expanded'] ?? 0) + 1]);
            $html = ArticleHtml::fromMarkdown(implode("\n\n", $run->state['parts']));
        }
        if (ArticleHtml::words($html) < 100) {
            $run->remember(['parts' => []]);
            throw AiException::transient('invalid_output', 'The AI provider returned almost no text.');
        }
        $this->saveDraft($run, $schedule, $brief, $plan, $html);

        return 'seo';
    }

    /** @return array<string, mixed> */
    private function plan(BlogGenerationRun $run, ArticleBrief $brief, ArticleWriter $writer): array
    {
        $titles = BlogPost::query()->latest('id')->limit(1000)->pluck('title')->all();
        $similar = array_filter($titles, fn ($t) => TextSimilarity::score($t, $brief->topic) > 0.1);
        $plan = $writer->plan($run, $brief, array_slice(array_values($similar), 0, 15));

        $plan['title'] = trim(Str::limit(trim((string) $plan['title']), 200, '')) ?: $brief->topic;
        $plan['primary_keyword'] = trim(Str::limit(trim($brief->primaryKeyword ?: (string) $plan['primary_keyword']), 120, ''));
        $plan['secondary_keywords'] = array_values(array_filter(array_map(fn ($k) => is_string($k) ? trim($k) : '', (array) $plan['secondary_keywords'])));
        $plan['outline'] = array_values(array_filter((array) $plan['outline'], fn ($s) => is_array($s) && trim((string) ($s['heading'] ?? '')) !== ''));
        if (count($plan['outline']) < 3 || $plan['primary_keyword'] === '') {
            throw AiException::transient('invalid_output', 'The outline was incomplete.');
        }
        foreach ($titles as $title) {
            if (TextSimilarity::score($title, $plan['title']) >= 0.8) {
                throw AiException::transient('duplicate', "The proposed title is too close to \"{$title}\".");
            }
        }

        return $plan;
    }

    private function saveDraft(BlogGenerationRun $run, BlogGenerationSchedule $schedule, ArticleBrief $brief, array $plan, string $html): void
    {
        $post = DB::transaction(function () use ($schedule, $brief, $plan, $html) {
            // One article per calendar entry: a repeated save updates the draft it made before.
            $post = BlogPost::query()->firstOrNew(['generation_schedule_id' => $schedule->id]);
            if ($post->exists && $post->status !== 'draft') {
                return $post;
            }
            $post->fill([
                'title' => $plan['title'], 'slug' => $post->slug ?: BlogSlug::unique($plan['title']), 'content' => $html,
                'category' => $brief->category ?: Str::limit(trim((string) $plan['category']), 80, '') ?: ($brief->categories[0] ?? 'Guides'),
                'tags' => BlogSlug::tags($plan['tags']), 'status' => 'draft', 'is_ai_generated' => true, 'focus_keyword' => $plan['primary_keyword'],
                'secondary_keywords' => array_slice($plan['secondary_keywords'], 0, 8), 'reading_time_minutes' => max(1, (int) ceil(ArticleHtml::words($html) / 220)),
                'author_id' => $schedule->requested_by,
            ])->save();
            $schedule->topic?->update(['status' => 'used']);

            return $post;
        });
        $run->update(['blog_post_id' => $post->id]);
        BlogGenerationLog::write('draft', 'Draft saved: '.ArticleHtml::words($html).' words.', $run);
    }
}
