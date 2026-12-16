<?php

namespace App\Domain\Content\Services;

use App\Domain\Catalog\Enums\ProductStatus;
use App\Domain\Catalog\Models\Category;
use App\Domain\Catalog\Models\Product;
use App\Domain\Content\Models\BlogPost;
use App\Models\User;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Generates SEO-optimized blog posts using the Super Admin's configured AI provider,
 * grounded in real published directory products & categories for internal linking.
 * Falls back to a rich, deterministic directory roundup if AI is disabled or unreachable.
 */
final class AutoBlogGenerator
{
    /**
     * @param  array{
     *     topic?: ?string,
     *     focus_keyword?: ?string,
     *     format?: ?string,
     *     tone?: ?string,
     *     category_id?: ?int,
     *     auto_publish?: bool,
     * }  $options
     */
    public function generate(array $options = [], ?User $author = null): BlogPost
    {
        $format = in_array($options['format'] ?? '', ['roundup', 'guide', 'comparison', 'spotlight', 'trends'], true)
            ? (string) $options['format']
            : 'roundup';
        $tone = trim((string) ($options['tone'] ?? 'authoritative and practical'));
        $autoPublish = (bool) ($options['auto_publish'] ?? false);

        // Pick relevant directory category & published products for real internal links.
        $category = ! empty($options['category_id'])
            ? Category::query()->find((int) $options['category_id'])
            : Category::query()->inRandomOrder()->first();

        $productsQuery = Product::query()
            ->where('status', ProductStatus::Published->value)
            ->orderByDesc('votes_count')
            ->limit(6);

        if ($category) {
            $byCat = (clone $productsQuery)
                ->whereHas('categories', fn ($q) => $q->where('categories.id', $category->id))
                ->get(['id', 'name', 'slug', 'tagline', 'pricing_model']);
            $products = $byCat->count() >= 2 ? $byCat : $productsQuery->get(['id', 'name', 'slug', 'tagline', 'pricing_model']);
        } else {
            $products = $productsQuery->get(['id', 'name', 'slug', 'tagline', 'pricing_model']);
        }

        $topic = trim((string) ($options['topic'] ?? ''));
        if ($topic === '') {
            $catName = $category?->name ?? 'AI & Micro-SaaS';
            $topic = match ($format) {
                'guide' => "How to Choose the Best {$catName} Tools in ".now()->year,
                'comparison' => "Top {$catName} Tools Compared: Features, Pricing & Use Cases",
                'trends' => "{$catName} Trends Shaping Modern Software Teams in ".now()->year,
                default => "Best {$catName} Tools to Try in ".now()->year,
            };
        }

        $focusKeyword = trim((string) ($options['focus_keyword'] ?? ''));
        if ($focusKeyword === '') {
            $focusKeyword = Str::lower(Str::words($topic, 4, ''));
        }

        $generated = $this->generateWithAi($topic, $focusKeyword, $format, $tone, $category, $products)
            ?? $this->buildFallbackArticle($topic, $focusKeyword, $format, $category, $products);

        $title = Str::limit(trim((string) ($generated['title'] ?? $topic)), 220, '');
        $slug = $this->uniqueSlug((string) ($generated['slug'] ?? $title));
        $excerpt = Str::limit(trim((string) ($generated['excerpt'] ?? '')), 480, '');
        $content = trim((string) ($generated['content'] ?? ''));
        $metaTitle = Str::limit(trim((string) ($generated['meta_title'] ?? $title)), 155, '');
        $metaDesc = Str::limit(trim((string) ($generated['meta_description'] ?? $excerpt)), 300, '');
        $faqSchema = is_array($generated['faq_schema'] ?? null) ? array_values($generated['faq_schema']) : [];
        $tags = is_array($generated['tags'] ?? null)
            ? array_values(array_unique(array_filter(array_map('strval', $generated['tags']))))
            : [$category?->name ?? 'AI Tools', 'SaaS'];
        $secondaryKeywords = is_array($generated['secondary_keywords'] ?? null)
            ? array_values(array_unique(array_filter(array_map('strval', $generated['secondary_keywords']))))
            : [];

        $analysis = SeoAnalyzer::analyze([
            'title' => $title,
            'slug' => $slug,
            'excerpt' => $excerpt,
            'content' => $content,
            'meta_title' => $metaTitle,
            'meta_description' => $metaDesc,
            'focus_keyword' => $focusKeyword,
            'faq_schema' => $faqSchema,
        ]);

        return BlogPost::query()->create([
            'title' => $title,
            'slug' => $slug,
            'excerpt' => $excerpt,
            'content' => $content,
            'category' => trim((string) ($generated['category'] ?? $category?->name ?? 'Guides')),
            'tags' => array_slice($tags, 0, 8),
            'status' => $autoPublish ? 'published' : 'draft',
            'is_featured' => false,
            'is_ai_generated' => true,
            'reading_time_minutes' => $analysis['reading_time_minutes'],
            'published_at' => $autoPublish ? now() : null,
            'meta_title' => $metaTitle,
            'meta_description' => $metaDesc,
            'focus_keyword' => $focusKeyword,
            'secondary_keywords' => array_slice($secondaryKeywords, 0, 8),
            'seo_score' => $analysis['score'],
            'faq_schema' => $faqSchema,
            'author_id' => $author?->id,
        ]);
    }

    /**
     * @param  \Illuminate\Support\Collection<int, Product>  $products
     * @return array<string, mixed>|null
     */
    private function generateWithAi(
        string $topic,
        string $focusKeyword,
        string $format,
        string $tone,
        ?Category $category,
        $products,
    ): ?array {
        $driver = (string) config('ai.driver', 'mock');
        $apiKey = trim((string) config('ai.openai.api_key', ''));
        if ($driver !== 'openai' || $apiKey === '') {
            return null;
        }

        $baseUrl = rtrim((string) config('ai.openai.base_url', 'https://api.openai.com/v1'), '/');
        $model = (string) config('ai.openai.model', 'gpt-4o-mini');
        $appName = (string) config('app.name', 'AI SaaS Directory');

        $productLines = $products->map(fn (Product $p) => sprintf(
            '- %s (/products/%s) — %s [%s]',
            $p->name,
            $p->slug,
            $p->tagline ?: 'SaaS tool',
            is_string($p->pricing_model) ? $p->pricing_model : ($p->pricing_model?->value ?? 'freemium')
        ))->implode("\n");

        $catLine = $category ? "Category link: [{$category->name}](/categories/{$category->slug})" : 'Directory link: [Explore Products](/products)';

        $system = <<<PROMPT
You are a senior SEO content strategist writing for {$appName}.
Return ONLY a valid JSON object (no markdown fences) with these exact keys:
{
  "title": "Compelling SEO H1 title (50-65 chars) containing the focus keyword",
  "slug": "kebab-case-url-slug-containing-focus-keyword",
  "excerpt": "2-sentence summary (130-160 chars) containing the focus keyword",
  "meta_title": "SEO meta title (50-60 chars) containing the focus keyword",
  "meta_description": "SEO meta description (135-155 chars) with call to action",
  "category": "Short category name",
  "tags": ["tag1", "tag2", "tag3", "tag4"],
  "secondary_keywords": ["kw1", "kw2", "kw3"],
  "content": "Full 700-1000 word Markdown article with ## and ### headings, intro mentioning the focus keyword, bullet takeaways, natural internal Markdown links to the provided /products/... and /categories/... URLs, and a concise conclusion.",
  "faq_schema": [
    {"question": "Question 1?", "answer": "Clear 2-sentence answer."},
    {"question": "Question 2?", "answer": "Clear 2-sentence answer."},
    {"question": "Question 3?", "answer": "Clear 2-sentence answer."}
  ]
}
PROMPT;

        $user = <<<PROMPT
Topic: {$topic}
Focus Keyword: {$focusKeyword}
Article Format: {$format}
Tone: {$tone}
{$catLine}
Featured directory products you should naturally link to using their exact relative paths:
{$productLines}
PROMPT;

        try {
            $response = Http::withToken($apiKey)
                ->timeout(45)
                ->acceptJson()
                ->post($baseUrl.'/chat/completions', [
                    'model' => $model,
                    'temperature' => 0.4,
                    'max_tokens' => 2200,
                    'response_format' => ['type' => 'json_object'],
                    'messages' => [
                        ['role' => 'system', 'content' => $system],
                        ['role' => 'user', 'content' => $user],
                    ],
                ]);

            if (! $response->successful()) {
                Log::warning('AutoBlogGenerator AI call failed', ['status' => $response->status()]);

                return null;
            }

            $raw = (string) data_get($response->json(), 'choices.0.message.content', '');
            $raw = trim(preg_replace('/^```(?:json)?\s*|\s*```$/i', '', $raw) ?? '');
            $decoded = json_decode($raw, true);

            return is_array($decoded) && ! empty($decoded['content']) ? $decoded : null;
        } catch (\Throwable $e) {
            Log::warning('AutoBlogGenerator exception', ['error' => $e->getMessage()]);

            return null;
        }
    }

    /**
     * Deterministic SEO-optimized fallback article grounded in real directory products.
     *
     * @param  \Illuminate\Support\Collection<int, Product>  $products
     * @return array<string, mixed>
     */
    private function buildFallbackArticle(
        string $topic,
        string $focusKeyword,
        string $format,
        ?Category $category,
        $products,
    ): array {
        $year = now()->year;
        $catName = $category?->name ?? 'AI & SaaS';
        $catLink = $category ? "[{$category->name}](/categories/{$category->slug})" : '[all products](/products)';

        $title = Str::contains(strtolower($topic), strtolower($focusKeyword))
            ? $topic
            : "{$topic}: {$focusKeyword}";
        $metaTitle = Str::limit($title, 60, '');
        $excerpt = "Discover {$focusKeyword} in {$year}. Compare curated tools, pricing, and real maker launches on our {$catName} directory.";
        $metaDesc = Str::limit($excerpt, 155, '');

        $sections = [];
        $sections[] = "Finding the right **{$focusKeyword}** can save hours every week and give lean teams an unfair advantage. In this guide, we break down what matters most when evaluating {$catName} solutions and highlight standout tools from our {$catLink} directory.";
        $sections[] = "## Why {$focusKeyword} Matters in {$year}\n\nModern teams expect fast onboarding, transparent pricing, and workflow integrations out of the box. Instead of stitching together bloated legacy suites, focused micro-SaaS and AI tools let you solve specific bottlenecks quickly.\n\n- **Faster time-to-value:** Start shipping results in minutes rather than weeks.\n- **Predictable pricing:** Pick free, freemium, or transparent subscription tiers.\n- **Community-vetted launches:** Follow live [product launches](/launches) and real user reviews.";

        if ($products->isNotEmpty()) {
            $productMd = "## Top Picks to Explore\n\nHere are standout products currently listed in our directory:\n\n";
            foreach ($products as $p) {
                $pricing = is_string($p->pricing_model) ? $p->pricing_model : ($p->pricing_model?->value ?? 'Flexible');
                $tagline = $p->tagline ?: 'A focused SaaS tool built for modern workflows.';
                $productMd .= "### [{$p->name}](/products/{$p->slug})\n\n{$tagline}\n\n- **Pricing model:** ".ucfirst($pricing)."\n- **Explore listing:** [View {$p->name} reviews & details](/products/{$p->slug})\n\n";
            }
            $sections[] = trim($productMd);
        }

        $sections[] = "## How to Evaluate Your Shortlist\n\nBefore committing to an annual plan, test two or three options side by side against your real workflow:\n\n1. **Core workflow fit:** Does it solve your primary bottleneck without extra manual steps?\n2. **Integration ecosystem:** Check whether it connects cleanly with your existing stack.\n3. **Maker velocity:** Look for active updates, responsive support, and transparent roadmaps.\n4. **Total cost of ownership:** Factor in seat limits, usage caps, and export options.";
        $sections[] = "## Final Thoughts\n\nThe {$catName} landscape moves fast. Bookmark our {$catLink} hub or browse [today's live launches](/launches) to catch new releases as soon as makers ship them.";

        $faq = [
            [
                'question' => "What should I look for when choosing {$focusKeyword}?",
                'answer' => 'Focus on workflow fit, transparent pricing, active maker support, and verified user reviews before committing to a paid plan.',
            ],
            [
                'question' => "Are there free or freemium {$catName} options available?",
                'answer' => "Yes — many products in our {$catName} directory offer generous free tiers or free trials so you can validate fit first.",
            ],
            [
                'question' => 'How can I submit my own tool to the directory?',
                'answer' => 'Create a free account and use the Submit Product button in the navigation bar to draft and schedule your launch.',
            ],
        ];

        return [
            'title' => $title,
            'slug' => Str::slug($title),
            'excerpt' => $excerpt,
            'meta_title' => $metaTitle,
            'meta_description' => $metaDesc,
            'category' => $catName,
            'tags' => [$catName, 'SaaS', 'AI Tools', ucfirst($format)],
            'secondary_keywords' => ["best {$catName} tools", "{$catName} software {$year}", 'micro-saas directory'],
            'content' => implode("\n\n", $sections),
            'faq_schema' => $faq,
        ];
    }

    private function uniqueSlug(string $raw): string
    {
        $base = Str::slug($raw) ?: 'post-'.Str::lower(Str::random(6));
        $base = Str::limit($base, 150, '');
        $candidate = $base;
        $i = 2;
        while (BlogPost::withTrashed()->where('slug', $candidate)->exists()) {
            $candidate = $base.'-'.$i;
            $i++;
        }

        return $candidate;
    }
}
