<?php

namespace App\Domain\Content\Jobs;

use App\Domain\Content\Automation\Ai\RunStopped;
use App\Domain\Content\Automation\ArticleBrief;
use App\Domain\Content\Automation\ArticleHtml;
use App\Domain\Content\Automation\ArticleValidator;
use App\Domain\Content\Automation\ArticleWriter;
use App\Domain\Content\Enums\BlogScheduleStatus;
use App\Domain\Content\Models\BlogAutomationSettings;
use App\Domain\Content\Models\BlogGenerationLog;
use App\Domain\Content\Models\BlogGenerationRun;
use App\Domain\Content\Models\BlogPost;

/** Rules plus an editorial review by the model, one automatic correction, then the verdict. */
class ValidateBlogContentJob extends BlogPipelineJob
{
    public const STAGE = 'validate';

    /** Problems a rewrite cannot solve. */
    private const NOT_FIXABLE = ['duplicate', 'avoided', 'metadata'];

    protected function work(BlogGenerationRun $run): ?string
    {
        $schedule = $this->schedule($run, BlogScheduleStatus::Optimizing);
        $post = $run->post()->first() ?? throw new RunStopped;
        $brief = ArticleBrief::for(BlogAutomationSettings::current(), $schedule);
        $writer = app(ArticleWriter::class);

        $checks = app(ArticleValidator::class)->check($post, $brief);
        $review = $writer->review($run, $brief, $post->title, $this->reviewText($post));
        $relevance = max(0, min(100, (int) $review['relevance']));
        $issues = array_values(array_filter((array) $review['issues'], fn ($i) => is_array($i) && isset($i['type'], $i['severity'], $i['problem'])));
        $major = array_values(array_filter($issues, fn ($i) => $i['severity'] === 'major'));
        $checks[] = [
            'key' => 'editorial', 'label' => 'Editorial review', 'status' => $major === [] ? 'pass' : 'fail',
            'message' => $major === [] ? count($issues).' minor remarks' : implode(' / ', array_map(fn ($i) => $i['problem'].(filled($i['quote'] ?? null) ? ' ("'.mb_substr((string) $i['quote'], 0, 120).'")' : ''), array_slice($major, 0, 6))),
        ];
        $checks[] = ['key' => 'relevance', 'label' => 'Relevance', 'status' => $relevance >= 50 ? 'pass' : 'fail', 'message' => "{$relevance} of 100"];

        $problems = ArticleValidator::failures($checks);
        $fixable = ArticleValidator::failures(array_filter($checks, fn ($c) => ! in_array($c['key'], self::NOT_FIXABLE, true)));
        $revisions = (int) ($run->state['revisions'] ?? 0);

        if ($fixable !== [] && count($fixable) === count($problems) && $revisions < (int) config('blog.quality.max_revisions')) {
            $this->revise($run, $post, $brief, $writer, $fixable);
            $run->remember(['revisions' => $revisions + 1]);
            BlogGenerationLog::write('revised', 'Corrected once: '.implode(' ', $fixable), $run);

            return self::STAGE; // check the new version in a fresh job
        }

        $post->update(['validation' => [
            'passed' => $problems === [], 'checks' => $checks, 'revisions' => $revisions, 'checked_at' => now()->toIso8601String(),
            'remarks' => array_slice(array_map(fn ($i) => (string) $i['problem'], array_filter($issues, fn ($i) => $i['severity'] !== 'major')), 0, 10),
        ]]);
        BlogGenerationLog::write('validated', $problems === [] ? 'All quality checks passed.' : 'Quality checks failed: '.implode(' ', $problems), $run, level: $problems === [] ? 'info' : 'warning');

        return 'schedule';
    }

    /** With link targets, so the reviewer can see which claims have a source. */
    private function reviewText(BlogPost $post): string
    {
        $faq = implode("\n", array_map(fn ($f) => "{$f['question']} {$f['answer']}", $post->faq_schema ?? []));

        return $post->content.($faq !== '' ? "\n<h2>FAQ</h2>\n".$faq : '');
    }

    /** @param list<string> $problems */
    private function revise(BlogGenerationRun $run, BlogPost $post, ArticleBrief $brief, ArticleWriter $writer, array $problems): void
    {
        $html = ArticleHtml::fromMarkdown($writer->revise($run, $brief, $post->title, (string) $post->focus_keyword, $post->content, $problems));
        if (ArticleHtml::words($html) < 0.6 * ArticleHtml::words($post->content)) {
            return; // it dropped half the article: keep ours, the review queue decides
        }
        $tools = app(ArticleHtml::class);
        $post->content = $tools->ensureInternalLinks($tools->cleanLinks($html, $brief->trustedLinks())[0], $post->title, $post->id, 'Related reading');
        OptimizeBlogSEOJob::score($post);
        $post->save();
    }
}
