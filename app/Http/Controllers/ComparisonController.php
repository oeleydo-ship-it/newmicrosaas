<?php

namespace App\Http\Controllers;

use App\Domain\Catalog\Enums\ProductStatus;
use App\Domain\Catalog\Models\Product;
use App\Domain\Catalog\Presenters\ProductCardPresenter;
use App\Support\Seo\PageTitle;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Side-by-side product comparison (/compare/{a}-vs-{b}[-vs-{c}[-vs-{d}]]).
 * Accepts 2 to 4 unique published product slugs; redirects non-canonical slug orders (301).
 */
class ComparisonController extends Controller
{
    public function index(Request $request): Response
    {
        $idsParam = trim((string) $request->query('ids', ''));
        if ($idsParam !== '') {
            $ids = array_values(array_unique(array_filter(
                array_map('intval', explode(',', $idsParam)),
                static fn (int $id): bool => $id > 0
            )));
            $ids = array_slice($ids, 0, 3);

            if (count($ids) >= 2) {
                $selected = Product::query()
                    ->whereIn('id', $ids)
                    ->where('status', ProductStatus::Published->value)
                    ->with(['categories:id,name,slug', 'tags:id,name,slug', 'features:id,product_id,title,description'])
                    ->get()
                    ->sortBy(fn (Product $p) => array_search($p->id, $ids, true))
                    ->values();

                if ($selected->count() >= 2) {
                    $ordered = $selected->map(fn (Product $p) => $this->formatForCompare($p))->all();

                    return Inertia::render('Compare/Show', [
                        'products' => $ordered,
                        'seo' => self::compareSeo($ordered) + ['canonical' => url('/compare?ids='.implode(',', $selected->pluck('id')->all()))],
                    ]);
                }
            }
        }

        $products = Product::query()
            ->where('status', ProductStatus::Published->value)
            ->orderByDesc('votes_count')
            ->orderBy('name')
            ->limit(60)
            ->get(['id', 'name', 'slug', 'tagline', 'logo_path'])
            ->map(fn (Product $p) => [
                'id' => $p->id,
                'name' => $p->name,
                'slug' => $p->slug,
                'tagline' => $p->tagline,
                'logo_url' => ProductCardPresenter::logoUrl($p->logo_path),
            ])
            ->values()
            ->all();

        return Inertia::render('Compare/Index', [
            'products' => $products,
            'max_products' => (int) config('discovery.compare.max', 4),
        ]);
    }

    public function show(Request $request, string $slugs): Response|RedirectResponse
    {
        $min = (int) config('discovery.compare.min', 2);
        $max = (int) config('discovery.compare.max', 4);

        $rawSlugs = array_values(array_filter(
            array_map(fn ($s) => strtolower(trim($s)), explode('-vs-', $slugs)),
            fn ($s) => $s !== '',
        ));
        $uniqueSlugs = array_values(array_unique($rawSlugs));

        if (count($uniqueSlugs) < $min || count($uniqueSlugs) > $max) {
            abort(422, "You can compare between {$min} and {$max} products at once.");
        }

        $canonicalSlugs = $uniqueSlugs;
        sort($canonicalSlugs, SORT_STRING);
        $canonicalParam = implode('-vs-', $canonicalSlugs);

        if ($slugs !== $canonicalParam) {
            return redirect()->route('compare.show', ['slugs' => $canonicalParam], 301);
        }

        $products = Product::query()
            ->whereIn('slug', $canonicalSlugs)
            ->where('status', ProductStatus::Published->value)
            ->with(['categories:id,name,slug', 'tags:id,name,slug', 'features:id,product_id,title,description'])
            ->get()
            ->keyBy('slug');

        if ($products->count() !== count($canonicalSlugs)) {
            abort(404);
        }

        $ordered = collect($canonicalSlugs)->map(fn (string $slug) => $this->formatForCompare($products->get($slug)))->values()->all();

        return Inertia::render('Compare/Show', [
            'products' => $ordered,
            'seo' => self::compareSeo($ordered) + ['canonical' => url("/compare/{$canonicalParam}")],
        ]);
    }

    /** @param  list<array<string, mixed>>  $products  @return array{title: string, description: string} */
    private static function compareSeo(array $products): array
    {
        $names = implode(' vs ', array_column($products, 'name'));

        return [
            'title' => PageTitle::extend(PageTitle::fit("Compare {$names}"), 'Features, pricing and reviews'),
            'description' => "{$names}: compare features, pricing and reviews side by side.",
        ];
    }

    /** @return array<string, mixed> */
    private function formatForCompare(Product $p): array
    {
        $pricing = $p->pricing_model instanceof \BackedEnum ? $p->pricing_model->value : $p->pricing_model;
        $type = $p->product_type instanceof \BackedEnum ? $p->product_type->value : $p->product_type;

        return [
            'id' => $p->id,
            'name' => $p->name,
            'slug' => $p->slug,
            'tagline' => $p->tagline ?? 'Unknown',
            'logo_url' => ProductCardPresenter::logoUrl($p->logo_path),
            'website_url' => ProductCardPresenter::safeUrl($p->website_url),
            'pricing_model' => $pricing !== null && $pricing !== '' && strtolower($pricing) !== 'unknown' ? $pricing : 'Unknown',
            'starting_price' => $p->starting_price,
            'has_free_tier' => in_array(strtolower((string) $pricing), ['free', 'freemium'], true),
            'tech_stack' => array_values(array_filter((array) ($p->tech_stack ?? []))),
            'indie_tags' => array_values(array_filter((array) ($p->indie_tags ?? []))),
            'product_type' => $type !== null && $type !== '' && strtolower($type) !== 'unknown' ? $type : 'Unknown',
            'votes_count' => (int) $p->votes_count,
            'rating_avg' => $p->reviews_count > 0 && $p->rating_avg !== null ? (float) $p->rating_avg : null,
            'reviews_count' => (int) $p->reviews_count,
            'categories' => $p->categories->map(fn ($c) => ['name' => $c->name, 'slug' => $c->slug])->values()->all(),
            'tags' => $p->tags->map(fn ($t) => ['name' => $t->name, 'slug' => $t->slug])->values()->all(),
            'features' => $p->features->map(fn ($f) => ['id' => $f->id, 'title' => $f->title])->values()->all(),
        ];
    }
}
