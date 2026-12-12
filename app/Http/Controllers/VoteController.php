<?php

namespace App\Http\Controllers;

use App\Domain\Catalog\Services\HomeFeed;
use App\Domain\Community\Services\VoteAbuseDetector;
use App\Domain\Community\Actions\ToggleProductVote;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class VoteController extends Controller
{
    public function store(Request $request, string $slug, ToggleProductVote $vote, VoteAbuseDetector $abuse): JsonResponse
    {
        $product = HomeFeed::published()->where('slug', $slug)->firstOrFail();

        $state = $vote->handle($request->user(), $product, true);
        if ($state->changed) {
            $abuse->handle($request->user(), $request->ip());
        }

        return response()->json($state->toArray());
    }

    public function destroy(Request $request, string $slug, ToggleProductVote $vote): JsonResponse
    {
        $product = HomeFeed::published()->where('slug', $slug)->firstOrFail();

        return response()->json($vote->handle($request->user(), $product, false)->toArray());
    }
}
