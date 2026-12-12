<?php

namespace App\Http\Controllers\Admin;

use App\Domain\Community\Actions\ModerateReview;
use App\Domain\Community\Models\Review;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** Moderator actions on reviews (hide / unhide). The policy is the inner guard behind the role middleware. */
class ReviewController extends AdminController
{
    public function hide(Request $request, int $review, ModerateReview $action): RedirectResponse|JsonResponse
    {
        $model = Review::withTrashed()->findOrFail($review);
        $this->authorize('hide', $model);
        $data = $request->validate(['reason' => ['nullable', 'string', 'max:500']]);
        $action->hide($request->user(), $model, $data['reason'] ?? null);

        return $request->wantsJson() ? response()->json(['hidden' => true]) : $this->toast(back(), 'Review hidden.');
    }

    public function unhide(Request $request, int $review, ModerateReview $action): RedirectResponse|JsonResponse
    {
        $model = Review::withTrashed()->findOrFail($review);
        $this->authorize('unhide', $model);
        $action->unhide($request->user(), $model);

        return $request->wantsJson() ? response()->json(['hidden' => false]) : $this->toast(back(), 'Review restored.');
    }
}
