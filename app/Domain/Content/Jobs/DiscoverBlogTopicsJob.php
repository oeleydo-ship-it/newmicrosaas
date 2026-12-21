<?php

namespace App\Domain\Content\Jobs;

use App\Domain\Content\Automation\ArticleBrief;
use App\Domain\Content\Automation\ArticleWriter;
use App\Domain\Content\Automation\TopicBacklog;
use App\Domain\Content\Automation\TrendRadar;
use App\Domain\Content\Models\BlogAutomationSettings;
use App\Domain\Content\Models\BlogGenerationLog;
use App\Domain\Content\Models\BlogGenerationRun;

/** Fills the topic backlog: first with what is in the news, then with lasting subjects when the backlog is low. */
class DiscoverBlogTopicsJob extends BlogPipelineJob
{
    public const STAGE = 'discover';

    protected function work(BlogGenerationRun $run): ?string
    {
        $settings = BlogAutomationSettings::current();
        $brief = ArticleBrief::for($settings);
        $topics = app(TopicBacklog::class);

        if ($settings->trends_enabled && ! isset($run->state['trends'])) {
            $run->remember(['trends' => $this->trends($run, $settings, $brief, $topics)]);

            return self::STAGE; // the rest in a fresh job, with its own time limit
        }
        if ($settings->trends_enabled && $run->requested_by === null && $topics->count() >= (int) config('blog.engine.min_backlog')) {
            return null;
        }

        $found = app(ArticleWriter::class)->topics($run, $brief, (int) config('blog.engine.discover_batch'), $topics->taken(), $topics->coverage());
        $added = 0;
        foreach ($found as $topic) {
            // Measured keyword data only ever comes from an admin.
            $added += $this->usable($topic, $brief) && $topics->add(array_diff_key($topic, ['search_volume' => 1, 'keyword_difficulty' => 1, 'priority' => 1]), 'ai') !== null ? 1 : 0;
        }
        $run->remember(['proposed' => count($found), 'added' => $added]);
        BlogGenerationLog::write('topics', "{$added} new topics added, ".(count($found) - $added).' skipped as duplicates or unsuitable.', $run);

        return null;
    }

    /** @return int topics added */
    private function trends(BlogGenerationRun $run, BlogAutomationSettings $settings, ArticleBrief $brief, TopicBacklog $topics): int
    {
        ['items' => $items, 'failed' => $failed] = app(TrendRadar::class)->latest();
        if ($failed !== []) {
            BlogGenerationLog::write('feeds', 'These news feeds could not be read: '.implode(', ', $failed).'.', $run, level: 'warning');
        }
        if ($items === []) {
            return 0; // no news is no reason to stop: lasting topics follow
        }

        $added = 0;
        $found = app(ArticleWriter::class)->trends($run, $brief, $settings->trendFocus(), (int) config('blog.trends.topics'), $items, $topics->taken());
        foreach ($found as $topic) {
            // Sources are looked up by number, so the model cannot make one up.
            $numbers = array_unique(array_filter((array) ($topic['reports'] ?? []), fn ($n) => is_int($n) && isset($items[$n - 1])));
            $sources = array_map(fn (int $n) => $items[$n - 1], array_slice(array_values($numbers), 0, (int) config('blog.trends.max_sources')));
            // A headline alone is not enough to write an article from.
            $substance = array_filter($sources, fn ($s) => mb_strlen($s['summary']) >= (int) config('blog.trends.min_summary_chars'));
            if ($substance !== [] && $this->usable($topic, $brief)) {
                $data = array_intersect_key($topic, array_flip(['title', 'primary_keyword', 'secondary_keywords', 'format', 'category', 'angle', 'relevance']));
                $added += $topics->add($data + ['sources' => $sources], 'trend') !== null ? 1 : 0;
            }
        }
        BlogGenerationLog::write('trends', count($items)." current reports read, {$added} trending topics added.", $run);

        return $added;
    }

    private function usable(mixed $topic, ArticleBrief $brief): bool
    {
        return is_array($topic) && is_string($topic['title'] ?? null) && $brief->avoided($topic['title'].' '.($topic['primary_keyword'] ?? '')) === null;
    }
}
