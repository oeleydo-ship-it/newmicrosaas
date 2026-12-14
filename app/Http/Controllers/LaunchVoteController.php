<?php

namespace App\Http\Controllers;

use App\Domain\Catalog\Enums\ProductStatus;
use App\Domain\Launch\Actions\ToggleLaunchVote;
use App\Domain\Launch\Enums\LaunchStatus;
use App\Domain\Launch\Models\Launch;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class LaunchVoteController extends Controller
{
    public function store(Request $request, string $slug, ToggleLaunchVote $toggle): JsonResponse
    {
        return $this->apply($request, $slug, true, $toggle);
    }

    public function destroy(Request $request, string $slug, ToggleLaunchVote $toggle): JsonResponse
    {
        return $this->apply($request, $slug, false, $toggle);
    }

    private function apply(Request $request, string $slug, bool $voted, ToggleLaunchVote $toggle): JsonResponse
    {
        $launch = Launch::query()
            ->where('slug', $slug)
            ->whereHas('product', fn ($q) => $q->where('status', ProductStatus::Published->value))
            ->firstOrFail();

        if ($launch->status !== LaunchStatus::Live) {
            return response()->json(['message' => 'Voting is only open while a launch is live.'], 422);
        }

        $state = $toggle->handle($request->user(), $launch, $voted);

        return response()->json(['voted' => $state->voted, 'count' => $state->count]);
    }
}
