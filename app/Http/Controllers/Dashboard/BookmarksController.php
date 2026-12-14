<?php

namespace App\Http\Controllers\Dashboard;

use App\Domain\Catalog\Models\Product;
use App\Domain\Catalog\Presenters\ProductCardPresenter;
use App\Domain\Catalog\Services\HomeFeed;
use App\Domain\Community\Services\ViewerVotes;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** The signed-in user's own bookmarks. There is deliberately no route that takes another user's id. */
class BookmarksController extends Controller
{
    public function index(Request $request): Response
    {
        $user = $request->user();

        $products = HomeFeed::published()
            ->join('bookmarks', 'bookmarks.product_id', '=', 'products.id')
            ->where('bookmarks.user_id', $user->id)
            ->select('products.*')->orderByDesc('bookmarks.created_at')->orderByDesc('bookmarks.id')
            ->with('categories:id,name,slug')
            ->paginate(12)->withQueryString();

        $products->through(fn (Product $p) => ProductCardPresenter::card($p));
        ViewerVotes::markPaginator($products, $user);

        return Inertia::render('Dashboard/Bookmarks', ['products' => $products]);
    }
}
