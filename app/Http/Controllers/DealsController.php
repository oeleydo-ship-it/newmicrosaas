<?php

namespace App\Http\Controllers;

use App\Domain\Catalog\Enums\ProductStatus;
use App\Domain\Catalog\Models\Product;
use App\Domain\Catalog\Presenters\ProductCardPresenter;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Dedicated /deals page listing all published products with active promo codes or perks. */
class DealsController extends Controller
{
    public function index(Request $request): Response
    {
        $deals = Product::query()
            ->where('status', ProductStatus::Published->value)
            // A deal is a description (perks can be automatic, so no code is needed) or, for older listings, a code.
            // Whitespace-only values from before validation existed do not count. Only published products are listed.
            ->where(function ($q) {
                // Postgres regex: at least one non-whitespace character (TRIM alone ignores newlines and tabs).
                $q->whereRaw("promo_description ~ '\\S'")
                    ->orWhereRaw("promo_code ~ '\\S'");
            })
            ->with('categories:id,name,slug')
            ->orderByDesc('votes_count')
            ->orderByDesc('id')
            ->paginate(24)
            ->through(fn (Product $p) => [
                ...ProductCardPresenter::card($p),
                'promo_code' => trim((string) $p->promo_code) ?: null,
                'promo_description' => trim((string) $p->promo_description) ?: null,
            ]);

        return Inertia::render('Products/Deals', [
            'deals' => $deals,
        ]);
    }
}
