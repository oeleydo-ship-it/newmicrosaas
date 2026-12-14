<?php

namespace App\Http\Controllers;

use App\Domain\Analytics\Jobs\TrackEvent;
use App\Domain\Analytics\Services\VisitorHasher;
use App\Domain\Catalog\Enums\ProductStatus;
use App\Domain\Catalog\Models\Product;
use App\Domain\Catalog\Presenters\ProductCardPresenter;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Outbound click tracker: records a queued PII-free `outbound_click` event and redirects strictly to the
 * stored product website_url (any user-supplied query parameters are ignored — never an open redirect).
 */
class OutboundController extends Controller
{
    public function show(Request $request, string $slug): RedirectResponse
    {
        $product = Product::query()
            ->where('slug', $slug)
            ->where('status', ProductStatus::Published->value)
            ->firstOrFail();

        $target = ProductCardPresenter::safeUrl($product->website_url);
        if ($target === null) {
            abort(404);
        }

        TrackEvent::dispatch(
            $product->id,
            TrackEvent::OUTBOUND_CLICK,
            VisitorHasher::fromRequest($request),
            now()->toIso8601String(),
        );

        return redirect()->away($target, 302);
    }
}
