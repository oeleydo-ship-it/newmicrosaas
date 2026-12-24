<?php

namespace App\Domain\Content\Jobs;

use App\Domain\Content\Automation\Ai\RunStopped;
use App\Domain\Content\Automation\ArticleBrief;
use App\Domain\Content\Automation\ArticleHtml;
use App\Domain\Content\Automation\ArticleWriter;
use App\Domain\Content\Automation\BlogSlug;
use App\Domain\Content\Enums\BlogScheduleStatus;
use App\Domain\Content\Models\BlogAutomationSettings;
use App\Domain\Content\Models\BlogGenerationLog;
use App\Domain\Content\Models\BlogGenerationRun;
use App\Domain\Content\Models\BlogPost;
use App\Domain\Content\Services\SeoAnalyzer;
use App\Support\Seo\PageTitle;
use Illuminate\Support\Str;

/** Metadata, slug, taxonomy, FAQ and internal links. The result is saved on the draft in one step. */
class OptimizeBlogSEOJob extends BlogPipelineJob
{
    public const STAGE = 'seo';

    protected function work(BlogGenerationRun $run): ?string
    {
        $schedule = $this->schedule($run, BlogScheduleStatus::Optimizing);
        $post = $run->post()->first() ?? throw new RunStopped;
        $settings = BlogAutomationSettings::current();
        $brief = ArticleBrief::for($settings, $schedule);
        $html = app(ArticleHtml::class);

        $seo = $brief->seo
            ? app(ArticleWriter::class)->seo($run, $brief, $post->title, (string) $post->focus_keyword, ArticleHtml::text($post->content))
            : [];
        $intro = ArticleHtml::text(ArticleHtml::sections($post->content)[0]['html'] ?? $post->content);
        $value = fn (string $key, string $fallback, int $max): string => self::shorten(is_string($seo[$key] ?? null) && trim($seo[$key]) !== '' ? $seo[$key] : $fallback, $max);

        $title = $value('title', $post->title, 110);
        $post->fill([
            'title' => $title,
            'meta_title' => PageTitle::fit($value('meta_title', $title, 110)),
            'meta_description' => $value('meta_description', $intro, 160),
            'excerpt' => $value('excerpt', $intro, 280),
            'category' => $this->category($brief, (string) ($seo['category'] ?? $post->category)),
            'cover_image_alt' => $value('image_alt', $title, 160),
            'slug' => BlogSlug::unique($value('slug', $title, 100), $post->id),
        ]);
        if ($seo !== []) {
            $post->tags = BlogSlug::tags($seo['tags'] ?? null) ?: $post->tags;
            $post->secondary_keywords = BlogSlug::tags([...$post->secondary_keywords ?? [], ...(array) ($seo['secondary_keywords'] ?? [])]);
            $post->faq_schema = array_slice(array_values(array_filter(array_map(fn ($f) => [
                'question' => self::shorten((string) ($f['question'] ?? ''), 300), 'answer' => self::shorten((string) ($f['answer'] ?? ''), 1200),
            ], array_filter((array) ($seo['faq'] ?? []), 'is_array')), fn ($f) => $f['question'] !== '' && $f['answer'] !== '')), 0, 6);
        }

        [$content, $removed] = $html->cleanLinks($post->content, $brief->trustedLinks());
        $heading = self::shorten((string) ($seo['related_heading'] ?? ''), 80) ?: 'Related reading';
        $post->content = $html->ensureInternalLinks($content, $title.' '.$post->focus_keyword, $post->id, $heading);
        self::score($post);
        $post->save();

        $run->remember(['image_scene' => $value('image_scene', $title, 400)]);
        BlogGenerationLog::write('seo', "Metadata and links ready. SEO score {$post->seo_score}/100.".($removed === [] ? '' : ' Removed links: '.implode(', ', $removed)), $run);

        return $settings->image_provider !== 'none' && blank($post->cover_image_url) ? 'image' : 'validate';
    }

    /** One of the configured categories when there are any. */
    private function category(ArticleBrief $brief, string $proposed): string
    {
        $proposed = trim(Str::limit(trim($brief->category ?: $proposed), 80, ''));
        if ($brief->categories === [] || $brief->category !== '') {
            return $proposed ?: 'Guides';
        }
        foreach ($brief->categories as $category) {
            if (mb_strtolower($category) === mb_strtolower($proposed)) {
                return $category;
            }
        }

        return (string) $brief->categories[0];
    }

    /** Cut at a word, without a dangling comma. */
    private static function shorten(string $text, int $max): string
    {
        $text = trim((string) preg_replace('/\s+/u', ' ', strip_tags($text)));
        if (mb_strlen($text) <= $max) {
            return $text;
        }
        $cut = mb_substr($text, 0, $max);

        return rtrim(mb_strrpos($cut, ' ') > $max / 2 ? mb_substr($cut, 0, (int) mb_strrpos($cut, ' ')) : $cut, " ,;:-–");
    }

    public static function score(BlogPost $post): void
    {
        $analysis = SeoAnalyzer::analyze($post->toArray());
        $post->seo_score = $analysis['score'];
        $post->reading_time_minutes = $analysis['reading_time_minutes'];
    }
}
