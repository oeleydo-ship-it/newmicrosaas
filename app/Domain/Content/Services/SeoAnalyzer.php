<?php

namespace App\Domain\Content\Services;

/**
 * Evaluates on-page SEO quality (0–100) and reading time for blog posts and CMS pages.
 */
final class SeoAnalyzer
{
    /**
     * @param  array{
     *     title?: ?string,
     *     slug?: ?string,
     *     excerpt?: ?string,
     *     content?: ?string,
     *     meta_title?: ?string,
     *     meta_description?: ?string,
     *     focus_keyword?: ?string,
     *     cover_image_url?: ?string,
     *     og_image_url?: ?string,
     *     faq_schema?: ?array
     * }  $data
     * @return array{score: int, reading_time_minutes: int, word_count: int, checks: list<array{key: string, label: string, passed: bool, tip: string}>}
     */
    public static function analyze(array $data): array
    {
        $title = trim((string) ($data['title'] ?? ''));
        $slug = strtolower(trim((string) ($data['slug'] ?? '')));
        $excerpt = trim((string) ($data['excerpt'] ?? ''));
        $content = trim((string) ($data['content'] ?? ''));
        $metaTitle = trim((string) ($data['meta_title'] ?? '')) ?: $title;
        $metaDesc = trim((string) ($data['meta_description'] ?? '')) ?: $excerpt;
        $kw = strtolower(trim((string) ($data['focus_keyword'] ?? '')));

        $plain = trim(preg_replace('/[#*`_>\[\]()!-]+/', ' ', strip_tags($content)) ?? '');
        $words = $plain === '' ? [] : preg_split('/\s+/', $plain);
        $wordCount = is_array($words) ? count(array_filter($words)) : 0;
        $readingTime = max(1, (int) ceil($wordCount / 220));

        $metaTitleLen = mb_strlen($metaTitle);
        $metaDescLen = mb_strlen($metaDesc);
        $firstParagraph = strtolower(mb_substr($plain, 0, 500).' '.$excerpt);

        $hasHeadings = (bool) preg_match('/^#{2,3}\s+.+/m', $content) || (bool) preg_match('/<h[23]\b/i', $content);
        $hasInternalLinks = (bool) preg_match('#(/products/|/categories/|/launches|/blog)#i', $content);
        $hasImage = trim((string) ($data['cover_image_url'] ?? '')) !== '' || trim((string) ($data['og_image_url'] ?? '')) !== '';
        $hasFaq = is_array($data['faq_schema'] ?? null) && count($data['faq_schema']) >= 2;

        $kwSlug = $kw !== '' ? str_replace(' ', '-', preg_replace('/[^a-z0-9\s-]+/', '', $kw) ?? '') : '';

        $checks = [
            [
                'key' => 'meta_title_length',
                'label' => 'Meta title length (35–65 chars)',
                'passed' => $metaTitleLen >= 35 && $metaTitleLen <= 65,
                'tip' => "Currently {$metaTitleLen} chars. Aim for 50–60 chars for Google SERPs.",
            ],
            [
                'key' => 'meta_desc_length',
                'label' => 'Meta description length (110–160 chars)',
                'passed' => $metaDescLen >= 110 && $metaDescLen <= 165,
                'tip' => "Currently {$metaDescLen} chars. Aim for 120–160 chars.",
            ],
            [
                'key' => 'focus_keyword_set',
                'label' => 'Focus keyword defined',
                'passed' => $kw !== '',
                'tip' => 'Set a primary focus keyword to optimize title, slug, and headings.',
            ],
            [
                'key' => 'kw_in_title',
                'label' => 'Focus keyword in title / meta title',
                'passed' => $kw !== '' && (str_contains(strtolower($title), $kw) || str_contains(strtolower($metaTitle), $kw)),
                'tip' => 'Include your focus keyword naturally in the article title.',
            ],
            [
                'key' => 'kw_in_slug',
                'label' => 'Focus keyword in URL slug',
                'passed' => $kwSlug !== '' && str_contains($slug, $kwSlug),
                'tip' => 'Use a clean URL slug containing your focus keyword.',
            ],
            [
                'key' => 'kw_in_intro',
                'label' => 'Focus keyword in intro / excerpt',
                'passed' => $kw !== '' && str_contains($firstParagraph, $kw),
                'tip' => 'Mention the focus keyword in the opening paragraph.',
            ],
            [
                'key' => 'word_count',
                'label' => 'Comprehensive length (500+ words)',
                'passed' => $wordCount >= 500,
                'tip' => "Currently {$wordCount} words. Long-form guides (600–1500 words) rank better.",
            ],
            [
                'key' => 'headings',
                'label' => 'Structured H2/H3 subheadings',
                'passed' => $hasHeadings,
                'tip' => 'Break up content with Markdown ## and ### headings.',
            ],
            [
                'key' => 'internal_links',
                'label' => 'Internal links to directory products/categories',
                'passed' => $hasInternalLinks,
                'tip' => 'Link to /products/... or /categories/... to boost crawl depth & conversions.',
            ],
            [
                'key' => 'rich_media_or_faq',
                'label' => 'Cover/OG image or FAQ rich schema',
                'passed' => $hasImage || $hasFaq,
                'tip' => 'Add a cover image or FAQ items for rich search snippets.',
            ],
        ];

        $passed = count(array_filter($checks, fn (array $c) => $c['passed']));
        $score = (int) round(($passed / count($checks)) * 100);

        return [
            'score' => $score,
            'reading_time_minutes' => $readingTime,
            'word_count' => $wordCount,
            'checks' => $checks,
        ];
    }
}
