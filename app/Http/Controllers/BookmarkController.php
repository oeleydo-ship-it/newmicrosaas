<?php

namespace App\Http\Controllers;

use App\Domain\Catalog\Models\Product;
use App\Domain\Catalog\Services\HomeFeed;
use App\Domain\Community\Actions\SetBookmark;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Private bookmarks. Both verbs are idempotent and answer {bookmarked}. Only published products can be saved. */
class BookmarkController extends Controller
{
    public function store(Request $request, string $slug, SetBookmark $bookmark): JsonResponse
    {
        $product = HomeFeed::published()->where('slug', $slug)->firstOrFail();
        $bookmark->handle($request->user(), $product, true);

        return response()->json(['bookmarked' => true]);
    }

    /** A product that was unpublished since can still be un-saved. */
    public function destroy(Request $request, string $slug, SetBookmark $bookmark): JsonResponse
    {
        $product = Product::withTrashed()->where('slug', $slug)->firstOrFail();
        $bookmark->handle($request->user(), $product, false);

        return response()->json(['bookmarked' => false]);
    }
}
