<?php

namespace App\Domain\Content\Automation;

use App\Domain\Content\Models\BlogAutomationSettings;
use App\Domain\Content\Models\BlogGenerationSchedule;

/** What one article should be: the settings, with the choices made for this calendar entry and its topic on top. */
final class ArticleBrief
{
    /**
     * @param  list<string>  $secondaryKeywords
     * @param  list<string>  $targetKeywords
     * @param  list<string>  $categories
     * @param  list<string>  $avoid
     */
    public function __construct(
        public readonly string $topic,
        public readonly string $primaryKeyword,
        public readonly array $secondaryKeywords,
        public readonly string $format,
        public readonly string $angle,
        public readonly string $category,
        public readonly string $niche,
        public readonly string $audience,
        public readonly string $style,
        public readonly string $voice,
        public readonly string $language,
        public readonly int $minWords,
        public readonly int $maxWords,
        public readonly array $targetKeywords,
        public readonly array $categories,
        public readonly array $avoid,
        public readonly bool $seo,
        /** @var list<array{outlet: string, title: string, url: string, date: string, summary: string}> news reports the article rests on */
        public readonly array $sources = [],
    ) {}

    public static function for(BlogAutomationSettings $s, ?BlogGenerationSchedule $schedule = null): self
    {
        $topic = $schedule?->topic;
        $min = (int) ($schedule?->option('min_words') ?? $s->min_words);

        return new self(
            (string) $topic?->title, (string) $topic?->primary_keyword, $topic?->secondary_keywords ?? [],
            (string) ($schedule?->option('format') ?? $topic?->format ?? 'guide'), (string) $topic?->angle, (string) ($schedule?->option('category') ?? $topic?->category ?? ''),
            $s->niche ?: 'AI tools, SaaS and micro-SaaS products', $s->audience ?: 'Founders, makers and small teams choosing software',
            (string) ($schedule?->option('writing_style') ?? $s->writing_style), (string) $s->brand_voice, $s->language ?: 'English',
            $min, max($min, (int) ($schedule?->option('max_words') ?? $s->max_words)),
            $s->target_keywords ?? [], $s->categories ?? [], $s->topics_to_avoid ?? [], $s->seo_enabled, $topic?->sources ?? [],
        );
    }

    /** @return list<string> links that need no check: they came out of the publisher's own feed (Hacker News lists other people's) */
    public function trustedLinks(): array
    {
        return array_column(array_filter($this->sources, fn ($s) => $s['outlet'] !== 'Hacker News'), 'url');
    }

    public function targetWords(): int
    {
        return intdiv($this->minWords + $this->maxWords, 2);
    }

    /** The first topic to avoid that the text mentions, if any. */
    public function avoided(string $text): ?string
    {
        foreach ($this->avoid as $term) {
            $term = trim((string) $term);
            if ($term !== '' && self::occurrences($term, $text) > 0) {
                return $term;
            }
        }

        return null;
    }

    /** Whole-word, case-insensitive count in any script. */
    public static function occurrences(string $phrase, string $text): int
    {
        return (int) preg_match_all('/(?<![\p{L}\p{N}])'.preg_quote(mb_strtolower(trim($phrase)), '/').'(?![\p{L}\p{N}])/u', mb_strtolower($text));
    }
}
