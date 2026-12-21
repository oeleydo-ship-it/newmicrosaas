<?php

namespace App\Domain\Content\Automation;

use App\Domain\Content\Models\BlogPost;

/** The checks an article must pass before the automation may publish it. A failed check sends it to the review queue. */
class ArticleValidator
{
    public function __construct(private readonly ArticleHtml $html) {}

    /**
     * @return list<array{key: string, label: string, status: 'pass'|'warn'|'fail', message: string}>
     */
    public function check(BlogPost $post, ArticleBrief $brief): array
    {
        $q = config('blog.quality');
        $content = (string) $post->content;
        $text = ArticleHtml::text($content);
        $faq = implode(' ', array_map(fn ($f) => ($f['question'] ?? '').' '.($f['answer'] ?? ''), $post->faq_schema ?? []));
        $words = ArticleHtml::words($content);
        $checks = [];
        $add = function (string $key, string $label, bool $ok, string $problem, string $good = '', string $level = 'fail') use (&$checks) {
            $checks[] = ['key' => $key, 'label' => $label, 'status' => $ok ? 'pass' : $level, 'message' => $ok ? $good : $problem];
        };

        $minimum = (int) floor($brief->minWords * $q['min_length_ratio']);
        $add('length', 'Length', $words >= $minimum, "{$words} words; at least {$minimum} are needed.", "{$words} words");

        $headings = ArticleHtml::headings($content);
        $problem = self::headingProblem($headings);
        $add('headings', 'Heading structure', $problem === null, (string) $problem, count($headings).' headings');

        [$ok, $message] = self::readability($content, $brief->language, $q);
        $add('readability', 'Readability', $ok, $message, $message);

        $missing = array_keys(array_filter([
            'SEO title' => blank($post->meta_title), 'meta description' => blank($post->meta_description), 'excerpt' => blank($post->excerpt), 'category' => blank($post->category),
            'focus keyword' => blank($post->focus_keyword), 'image alt text' => filled($post->cover_image_url) && blank($post->cover_image_alt),
        ]));
        $add('metadata', 'Metadata', $missing === [], 'Missing: '.implode(', ', $missing).'.');
        $long = array_keys(array_filter(['the SEO title has more than 65 characters' => mb_strlen((string) $post->meta_title) > 65, 'the meta description has more than 165 characters' => mb_strlen((string) $post->meta_description) > 165]));
        $add('metadata_length', 'Metadata length', $long === [], ucfirst(implode('; ', $long)).'.', level: 'warn');

        $keyword = trim((string) $post->focus_keyword);
        if ($keyword !== '') {
            $uses = ArticleBrief::occurrences($keyword, $text);
            // Per 100 words of text; the limit counts uses of the phrase, whatever its length.
            $density = $words === 0 ? 0 : 100 * $uses / $words;
            $add('keyword_stuffing', 'No keyword stuffing', $density <= $q['max_keyword_density'], "\"{$keyword}\" appears {$uses} times in {$words} words.", $uses === 1 ? 'Used once' : "Used {$uses} times");
            $add('keyword_use', 'Keyword placement', $uses > 0 && ArticleBrief::occurrences($keyword, $post->title.' '.$post->meta_title) > 0, 'The primary keyword is missing from the title or the text.', level: 'warn');
        }

        $links = ArticleHtml::internalLinkCount($content);
        $add('internal_links', 'Internal links', $links >= $q['min_internal_links'], "Only {$links} internal links.", "{$links} internal links", 'warn');
        [, $broken] = $this->html->cleanLinks($content, $brief->trustedLinks());
        $add('links', 'Working links', $broken === [], 'Broken or unconfirmed: '.implode(', ', array_slice($broken, 0, 5)));

        $match = self::duplicateOf($post, $text, $q);
        $add('duplicate', 'Original content', $match === null, "Too close to the existing article \"{$match}\".");

        if ($brief->sources !== []) {
            $cited = array_intersect(array_column($brief->sources, 'url'), ArticleHtml::hrefs($content));
            $add('sources', 'News sources', $cited !== [], 'The article is about current news but links none of the reports it is based on.', count($cited).' linked');
            $copied = array_filter($brief->sources, fn ($s) => TextSimilarity::phraseOverlap($s['summary'], $text) > (float) config('blog.trends.copy_limit'));
            $add('own_words', 'Own words', $copied === [], 'Sentences are too close to the report by '.implode(', ', array_column($copied, 'outlet')).'. Say it in different words.');
        }

        $leftover = preg_match('/\b(?:lorem ipsum|as an ai\b|as a language model|TODO:|TBD\b)|\[(?:insert|your|link|company|name)\b[^\]]*\]/i', $text.' '.$faq, $m) ? $m[0] : null;
        $add('leftovers', 'No placeholder text', $leftover === null, "Contains \"{$leftover}\".");
        $claims = self::unsupportedClaims($content, $faq);
        $add('claims', 'Supported claims', $claims === [], 'No source is linked for: '.implode(' / ', array_slice($claims, 0, 4)));
        $avoid = $brief->avoided($post->title.' '.$keyword.' '.implode(' ', array_column($headings, 'text')));
        $add('avoided', 'Avoided topics', $avoid === null, "Covers \"{$avoid}\", which is on the list of topics to avoid.");

        return $checks;
    }

    /**
     * @param  list<array{status: string, label: string, message: string}>  $checks
     * @return list<string>
     */
    public static function failures(array $checks): array
    {
        return array_values(array_map(fn ($c) => "{$c['label']}: {$c['message']}", array_filter($checks, fn ($c) => $c['status'] === 'fail')));
    }

    /** @param list<array{level: int, text: string}> $headings */
    private static function headingProblem(array $headings): ?string
    {
        $names = array_map(fn ($h) => mb_strtolower($h['text']), $headings);
        $levels = array_column($headings, 'level');
        $previous = 1;
        foreach ($levels as $level) {
            if ($level > $previous + 1) {
                return 'A heading level is skipped.';
            }
            $previous = $level;
        }

        return match (true) {
            count(array_keys($levels, 2)) < 3 => 'Fewer than three H2 sections.',
            in_array(1, $levels, true) => 'The body contains an H1; the title is the only H1.',
            in_array('', $names, true) => 'A heading is empty.',
            count($names) !== count(array_unique($names)) => 'Two headings are the same.',
            default => null,
        };
    }

    /**
     * Sentences with measured or attributed claims and no link next to them.
     *
     * @return list<string>
     */
    private static function unsupportedClaims(string $html, string $faq): array
    {
        $found = [];
        preg_match_all('#<(p|li|td|blockquote|h[2-6])\b[^>]*>(.*?)</\1>#is', $html, $blocks);
        foreach ([...$blocks[2], $faq] as $block) {
            if (preg_match('#<a\b[^>]*href="https?://#i', $block)) {
                continue; // cites a source; whether it answers is checked separately
            }
            foreach (preg_split('/(?<=[.!?])\s+/u', ArticleHtml::text($block)) ?: [] as $sentence) {
                $percent = preg_match('/\b\d+(?:[.,]\d+)?\s?(?:%|percent\b)/iu', $sentence) && ! preg_match('/\b(?:if|example|say|suppose|imagine|assume)\b|e\.g\.|\b100\s?%/iu', $sentence);
                $study = preg_match('/\b(?:according to (?:a|the|recent|new)\b.*\b(?:study|survey|report|research)\b|(?:studies|research|surveys?) (?:show|shows|found|finds|suggests?|indicates?|proves?|reveals?)\b|a (?:recent )?(?:study|survey) (?:by|from|of|found)\b)/iu', $sentence);
                $quote = preg_match('/["“][^"”]{25,}["”]\s*,?\s*(?:said|says|explains|notes|according to|[-–—]\s*\p{Lu})/u', $sentence);
                if ($percent || $study || $quote) {
                    $found[] = mb_substr($sentence, 0, 160);
                }
            }
        }

        return array_values(array_unique($found));
    }

    private static function duplicateOf(BlogPost $post, string $text, array $q): ?string
    {
        foreach (BlogPost::query()->whereKeyNot($post->id ?? 0)->select(['id', 'title', 'content'])->lazyById(100) as $other) {
            if (TextSimilarity::fingerprint($other->title) === TextSimilarity::fingerprint($post->title)
                || TextSimilarity::score($other->title, $post->title) >= 0.8
                || TextSimilarity::phraseOverlap(ArticleHtml::text((string) $other->content), $text) >= $q['content_similarity']) {
                return $other->title;
            }
        }

        return null;
    }

    /** @return array{0: bool, 1: string} */
    private static function readability(string $html, string $language, array $q): array
    {
        $text = ArticleHtml::text($html, sentences: true);
        $sentences = array_filter(preg_split('/(?<=[.!?؟])\s+|(?<=。)/u', $text) ?: [], fn ($s) => preg_match('/\p{L}/u', $s));
        $words = ArticleHtml::split($text);
        if ($words === []) {
            return [false, 'There is no text.'];
        }
        $average = count($words) / max(1, count($sentences));
        if ($average > $q['max_sentence_words']) {
            return [false, 'Sentences are too long ('.round($average).' words on average).'];
        }
        if (! str_starts_with(strtolower($language), 'en')) {
            return [true, round($average).' words per sentence'];
        }
        $syllables = array_sum(array_map(fn ($w) => max(1, (int) preg_match_all('/[aeiouy]+/', (string) preg_replace('/(?<!l)e$/', '', strtolower($w)))), $words));
        $ease = (int) round(206.835 - 1.015 * $average - 84.6 * $syllables / count($words));
        $ok = $ease >= $q['min_flesch'];

        return [$ok, "Reading ease {$ease} of 100".($ok ? '' : " (at least {$q['min_flesch']} needed)").', '.round($average).' words per sentence'];
    }
}
