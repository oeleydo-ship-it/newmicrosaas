<?php

namespace App\Http\Controllers\Dashboard;

use App\Domain\Catalog\Models\Product;
use App\Domain\Community\Models\Review;
use App\Domain\Identity\Services\PublicIdentity;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ReviewsController extends Controller
{
    public function index(Request $request): Response
    {
        $user = $request->user();
        $perPage = (int) config('community.reviews.per_page', 10);

        $mine = Review::query()->where('user_id', $user->id)->with('product:id,name,slug')->latest('id')
            ->paginate($perPage, ['*'], 'mine_page')->withQueryString()
            ->through(fn (Review $r) => [
                'id' => $r->id,
                'rating' => $r->rating,
                'title' => $r->title,
                'body' => $r->body,
                'created_at' => $r->created_at?->toIso8601String(),
                'hidden' => $r->isHidden(),
                'owner_response' => $r->owner_response,
                'product' => ['name' => $r->product->name, 'slug' => $r->product->slug],
            ]);

        $ownedIds = Product::query()->where('owner_id', $user->id)->pluck('id');
        $received = null;
        if ($ownedIds->isNotEmpty()) {
            $received = Review::query()->visible()->whereIn('product_id', $ownedIds)->with(['product:id,name,slug', 'user.profile'])->latest('id')
                ->paginate($perPage, ['*'], 'received_page')->withQueryString()
                ->through(fn (Review $r) => [
                    'id' => $r->id,
                    'rating' => $r->rating,
                    'title' => $r->title,
                    'body' => $r->body,
                    'created_at' => $r->created_at?->toIso8601String(),
                    'author' => PublicIdentity::name($r->user),
                    'responded' => $r->owner_response !== null,
                    'product' => ['name' => $r->product->name, 'slug' => $r->product->slug],
                ]);
        }

        return Inertia::render('Dashboard/Reviews', ['mine' => $mine, 'received' => $received]);
    }
}
