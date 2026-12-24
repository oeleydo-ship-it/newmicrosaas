<?php

namespace App\Http\Controllers;

use App\Domain\Catalog\Enums\ProductStatus;
use App\Domain\Catalog\Models\Product;
use App\Domain\Catalog\Presenters\ProductCardPresenter;
use App\Domain\Community\Services\ViewerVotes;
use App\Domain\Discovery\Services\AlternativesFinder;
use App\Domain\Discovery\Services\AlternativeTools;
use App\Support\Seo\PageTitle;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

/** Public alternatives hub (/alternatives), per-product alternatives (/products/{slug}/alternatives), and admin curation. */
class AlternativesController extends Controller
{
    public function index(): Response
    {
        $products = Product::query()
            ->where('status', ProductStatus::Published->value)
            ->with('categories:id,name,slug')
            ->orderByDesc('votes_count')
            ->orderBy('name')
            ->paginate(24)
            ->through(fn (Product $p) => [
                'id' => $p->id,
                'name' => $p->name,
                'slug' => $p->slug,
                'tagline' => $p->tagline,
                'logo_url' => ProductCardPresenter::logoUrl($p->logo_path),
                'categories' => $p->categories->map(fn ($c) => ['name' => $c->name, 'slug' => $c->slug])->values()->all(),
            ]);

        return Inertia::render('Products/AlternativesIndex', [
            'products' => $products,
            // Every generated tool page, on the first page only.
            'tools' => $products->currentPage() === 1 ? AlternativeTools::links(array_column(AlternativeTools::all(), 'name')) : [],
        ]);
    }

    public function show(Request $request, string $slug, AlternativesFinder $finder): Response
    {
        $product = Product::query()
            ->where('slug', $slug)
            ->where('status', ProductStatus::Published->value)
            ->with(['categories:id,name,slug', 'tags:id,name,slug'])
            ->firstOrFail();

        $alternatives = $finder->for($product, (int) config('discovery.alternatives.limit', 12));
        $cards = ViewerVotes::mark(
            $alternatives->map(function (Product $alt) use ($product) {
                $card = ProductCardPresenter::card($alt);
                $pair = [$product->slug, $alt->slug];
                sort($pair, SORT_STRING);
                $card['compare_url'] = '/compare/'.implode('-vs-', $pair);
                $card['is_curated'] = (bool) $alt->getAttribute('is_curated_alternative');

                return $card;
            })->values()->all(),
            $request->user(),
        );

        return Inertia::render('Products/Alternatives', [
            'product' => [
                'id' => $product->id,
                'name' => $product->name,
                'slug' => $product->slug,
                'tagline' => $product->tagline,
                'logo_url' => ProductCardPresenter::logoUrl($product->logo_path),
                'pricing_model' => ($product->pricing_model instanceof \BackedEnum ? $product->pricing_model->value : $product->pricing_model) ?? 'Unknown',
                'categories' => $product->categories->map(fn ($c) => ['name' => $c->name, 'slug' => $c->slug])->values()->all(),
            ],
            'alternatives' => $cards,
            'seo' => [
                'title' => PageTitle::fit("Best {$product->name} Alternatives"),
                'description' => "Compare the best alternatives to {$product->name}: features, pricing and community reviews.",
                'canonical' => url("/products/{$product->slug}/alternatives"),
            ],
        ]);
    }

    /**
     * Programmatic SEO route: /alternatives/{toolSlug} (e.g. /alternatives/notion, /alternatives/intercom).
     * Lists all published micro-SaaS alternatives tagged as replacing that tool with SoftwareApplication/ItemList JSON-LD.
     */
    public function byTool(Request $request, string $toolSlug): Response|RedirectResponse
    {
        $slug = strtolower(trim($toolSlug));
        $allTagged = Product::query()
            ->where('status', ProductStatus::Published->value)
            ->whereNotNull('alternatives_to')
            ->with(['categories:id,name,slug', 'tags:id,name,slug'])
            ->orderByDesc('votes_count')
            ->orderByDesc('id')
            ->get();

        $matched = collect();
        $displayTool = \Illuminate\Support\Str::title(str_replace('-', ' ', $slug));

        foreach ($allTagged as $p) {
            foreach ((array) ($p->alternatives_to ?? []) as $tool) {
                $tName = trim((string) $tool);
                if ($tName !== '' && \Illuminate\Support\Str::slug($tName) === $slug) {
                    $displayTool = $tName;
                    $matched->push($p);
                    break;
                }
            }
        }

        // Product pages used to link "Copy.ai" as copy-ai; its page is copyai.
        if ($matched->isEmpty() && ($known = AlternativeTools::sameNameSlug($slug)) !== null) {
            return redirect("/alternatives/{$known}", 301);
        }

        // Also match if there's an actual published product with that slug via AlternativesFinder.
        if ($matched->isEmpty()) {
            $source = Product::query()
                ->where('slug', $slug)
                ->where('status', ProductStatus::Published->value)
                ->first();
            if ($source !== null) {
                $displayTool = $source->name;
                $matched = app(AlternativesFinder::class)->for($source, 12);
            }
        }

        $cards = ViewerVotes::mark(
            $matched->map(fn (Product $p) => ProductCardPresenter::card($p))->values()->all(),
            $request->user(),
        );

        $canonical = url("/alternatives/{$slug}");
        $title = PageTitle::fit("Best {$displayTool} Alternatives (".now()->year.')');
        $description = "Compare ".count($cards)." indie and micro-SaaS alternatives to {$displayTool}. Explore pricing, free tiers, tech stacks, and real user reviews.";

        $jsonLd = [
            '@context' => 'https://schema.org',
            '@type' => 'ItemList',
            'name' => $title,
            'description' => $description,
            'url' => $canonical,
            'numberOfItems' => count($cards),
            'itemListElement' => array_values(array_map(function (array $c, int $idx) {
                $item = [
                    '@type' => 'SoftwareApplication',
                    'name' => $c['name'],
                    'applicationCategory' => $c['category']['name'] ?? 'BusinessApplication',
                    'operatingSystem' => 'Web',
                    'url' => url("/products/{$c['slug']}"),
                    'description' => $c['tagline'] ?? '',
                ];
                if (! empty($c['starting_price'])) {
                    $item['offers'] = [
                        '@type' => 'Offer',
                        'price' => preg_replace('/[^0-9.]/', '', (string) $c['starting_price']) ?: '0',
                        'priceCurrency' => 'USD',
                    ];
                }

                return [
                    '@type' => 'ListItem',
                    'position' => $idx + 1,
                    'item' => $item,
                ];
            }, $cards, array_keys($cards))),
        ];

        return Inertia::render('Products/AlternativeToTool', [
            'tool' => ['name' => $displayTool, 'slug' => $slug],
            'alternatives' => $cards,
            'related_tools' => AlternativeTools::related($slug),
            'seo' => [
                'title' => $title,
                'description' => $description,
                'canonical' => $canonical,
                'json_ld' => $jsonLd,
            ],
        ]);
    }

    public function pin(Request $request, Product $product): RedirectResponse
    {
        $validated = $request->validate([
            'alternative_product_id' => ['required', 'integer', 'exists:products,id', 'different:product_id'],
            'position' => ['sometimes', 'integer', 'min:0', 'max:999'],
        ]);

        $altId = (int) $validated['alternative_product_id'];
        if ($altId === $product->id) {
            return back()->withErrors(['alternative_product_id' => 'A product cannot be an alternative to itself.']);
        }

        DB::table('product_alternatives')->updateOrInsert(
            ['product_id' => $product->id, 'alternative_product_id' => $altId],
            [
                'position' => (int) ($validated['position'] ?? 0),
                'curated_by' => $request->user()->id,
                'updated_at' => now(),
                'created_at' => now(),
            ],
        );

        return back()->with('toast', ['id' => uniqid('t', true), 'message' => 'Curated alternative pinned.', 'variant' => 'success']);
    }

    public function unpin(Product $product, Product $alternative): RedirectResponse
    {
        DB::table('product_alternatives')
            ->where('product_id', $product->id)
            ->where('alternative_product_id', $alternative->id)
            ->delete();

        return back()->with('toast', ['id' => uniqid('t', true), 'message' => 'Curated alternative removed.', 'variant' => 'success']);
    }
}
