<?php

namespace App\Http\Controllers;

use App\Domain\Catalog\Enums\ProductStatus;
use App\Domain\Catalog\Models\Product;
use App\Domain\Catalog\Presenters\ProductCardPresenter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * Phase 4 AI Search Visibility & Interactive Discovery:
 * - GET /llms.txt          -> The brand and its key pages for LLMs, hand-written in resources/llms.txt
 * - GET /llms-full.txt     -> Clean Markdown directory index of the published products
 * - GET /api/v1/feed.json  -> Structured JSON catalog grouped by category
 * - GET /random            -> Redirects to a random published micro-SaaS product
 */
class DiscoveryFeedController extends Controller
{
    public function llmsTxt(): Response
    {
        return $this->markdown((string) file_get_contents(resource_path('llms.txt')));
    }

    public function llmsFullTxt(): Response
    {
        $markdown = Cache::remember('discovery:llms_full_txt:v1', 900, function () {
            $appName = (string) config('app.name', 'NewMicroSaaS');
            $siteUrl = rtrim(url('/'), '/');
            $grouped = $this->groupedProducts();

            $lines = [
                "# {$appName}",
                '',
                "> Curated directory of indie & AI micro-SaaS products, launches, alternatives, and community reviews.",
                '',
                "- Website: {$siteUrl}",
                "- JSON Feed: {$siteUrl}/api/v1/feed.json",
                "- Sitemap: {$siteUrl}/sitemap.xml",
                "- Deals & Perks: {$siteUrl}/deals",
                '',
            ];

            foreach ($grouped as $categoryName => $items) {
                $lines[] = "## {$categoryName}";
                $lines[] = '';
                foreach ($items as $p) {
                    $pricing = $p['starting_price']
                        ? "{$p['pricing_model']} ({$p['starting_price']})"
                        : $p['pricing_model'];
                    $desc = $p['tagline'] ?: $p['description'];
                    $lines[] = "- [{$p['name']}]({$p['directory_url']}) — {$desc} | Pricing: {$pricing} | Website: {$p['website_url']}";
                }
                $lines[] = '';
            }

            return implode("\n", $lines);
        });

        return $this->markdown($markdown);
    }

    private function markdown(string $text): Response
    {
        return response($text, 200, [
            'Content-Type' => 'text/markdown; charset=utf-8',
            'Cache-Control' => 'public, max-age=900',
        ]);
    }

    public function jsonFeed(): JsonResponse
    {
        $payload = Cache::remember('discovery:json_feed:v1', 900, function () {
            $grouped = $this->groupedProducts();

            return [
                'name' => (string) config('app.name', 'NewMicroSaaS'),
                'url' => url('/'),
                'generated_at' => now()->toIso8601String(),
                'total_products' => array_sum(array_map('count', $grouped)),
                'categories' => array_map(
                    static fn (string $name, array $items) => ['name' => $name, 'products' => $items],
                    array_keys($grouped),
                    array_values($grouped)
                ),
            ];
        });

        return response()->json($payload, 200, [
            'Cache-Control' => 'public, max-age=900',
            'Access-Control-Allow-Origin' => '*',
        ]);
    }

    public function random(): RedirectResponse
    {
        $product = Product::query()
            ->where('status', ProductStatus::Published->value)
            ->inRandomOrder()
            ->first(['slug']);

        if ($product === null) {
            return redirect()->route('discover');
        }

        return redirect()->route('products.show', $product->slug);
    }

    /** @return array<string, list<array<string, mixed>>> */
    private function groupedProducts(): array
    {
        $products = Product::query()
            ->where('status', ProductStatus::Published->value)
            ->with('categories:id,name,slug')
            ->orderByDesc('votes_count')
            ->orderBy('name')
            ->limit(500)
            ->get([
                'id',
                'name',
                'slug',
                'tagline',
                'description',
                'website_url',
                'pricing_model',
                'starting_price',
                'tech_stack',
                'indie_tags',
                'alternatives_to',
                'votes_count',
                'rating_avg',
                'promo_code',
                'promo_description',
            ]);

        $grouped = [];
        foreach ($products as $p) {
            $cat = $p->categories->first()?->name ?? 'General';
            $grouped[$cat][] = [
                'id' => $p->id,
                'name' => $p->name,
                'slug' => $p->slug,
                'directory_url' => url("/products/{$p->slug}"),
                'website_url' => ProductCardPresenter::safeUrl($p->website_url),
                'tagline' => $p->tagline,
                'description' => Str::limit(trim(strip_tags((string) ($p->description ?? ''))), 240),
                'pricing_model' => is_string($p->pricing_model) ? $p->pricing_model : ($p->pricing_model?->value ?? 'unknown'),
                'starting_price' => $p->starting_price,
                'tech_stack' => array_values(array_filter((array) ($p->tech_stack ?? []))),
                'indie_tags' => array_values(array_filter((array) ($p->indie_tags ?? []))),
                'alternatives_to' => array_values(array_filter((array) ($p->alternatives_to ?? []))),
                'votes_count' => (int) $p->votes_count,
                'rating_avg' => $p->rating_avg !== null ? (float) $p->rating_avg : null,
                'promo_code' => $p->promo_code,
                'promo_description' => $p->promo_description,
            ];
        }

        ksort($grouped);

        return $grouped;
    }
}
