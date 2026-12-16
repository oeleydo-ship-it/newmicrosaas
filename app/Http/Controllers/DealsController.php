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
            ->where(function ($q) {
                $q->where(fn ($s) => $s->whereNotNull('promo_code')->where('promo_code', '!=', ''))
                    ->orWhere(fn ($s) => $s->whereNotNull('promo_description')->where('promo_description', '!=', ''));
            })
            ->with('categories:id,name,slug')
            ->orderByDesc('votes_count')
            ->orderByDesc('id')
            ->paginate(24)
            ->through(fn (Product $p) => [
                ...ProductCardPresenter::card($p),
                'promo_code' => $p->promo_code,
                'promo_description' => $p->promo_description,
            ]);

        return Inertia::render('Products/Deals', [
            'deals' => $deals,
        ]);
    }
}
