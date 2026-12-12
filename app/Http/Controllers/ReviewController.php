<?php

namespace App\Http\Controllers;

use App\Domain\Catalog\Services\HomeFeed;
use App\Domain\Community\Actions\CreateReview;
use App\Domain\Community\Actions\DeleteReview;
use App\Domain\Community\Actions\ReportReview;
use App\Domain\Community\Actions\RespondToReview;
use App\Domain\Community\Actions\ToggleReviewHelpful;
use App\Domain\Community\Actions\UpdateReview;
use App\Domain\Community\Models\Review;
use App\Http\Requests\Community\ReviewReportRequest;
use App\Http\Requests\Community\ReviewRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class ReviewController extends Controller
{
    public function store(ReviewRequest $request, string $slug, CreateReview $create): JsonResponse|RedirectResponse
    {
        $product = HomeFeed::published()->where('slug', $slug)->firstOrFail();
        Gate::authorize('create', [Review::class, $product]);

        $review = $create->handle($request->user(), $product, $request->validated());

        return $this->done($request, 'Thanks, your review is published.', ['id' => $review->id], 201);
    }

    public function update(ReviewRequest $request, Review $review, UpdateReview $update): JsonResponse|RedirectResponse
    {
        Gate::authorize('update', $review);
        $update->handle($review, $request->validated());

        return $this->done($request, 'Your review was updated.');
    }

    public function destroy(Request $request, Review $review, DeleteReview $delete): JsonResponse|RedirectResponse
    {
        Gate::authorize('delete', $review);
        $delete->handle($review);

        return $this->done($request, 'Your review was deleted.');
    }

    public function helpful(Request $request, Review $review, ToggleReviewHelpful $toggle): JsonResponse|RedirectResponse
    {
        Gate::authorize('vote', $review);
        $state = $toggle->handle($request->user(), $review, true);

        return $request->wantsJson() ? response()->json($state) : back();
    }

    public function unhelpful(Request $request, Review $review, ToggleReviewHelpful $toggle): JsonResponse|RedirectResponse
    {
        Gate::authorize('vote', $review);
        $state = $toggle->handle($request->user(), $review, false);

        return $request->wantsJson() ? response()->json($state) : back();
    }

    public function report(ReviewReportRequest $request, Review $review, ReportReview $report): JsonResponse|RedirectResponse
    {
        Gate::authorize('report', $review);
        $report->handle($request->user(), $review, $request->validated('reason'), $request->validated('details'));

        return $this->done($request, 'Thanks, our moderators will take a look.', status: 201);
    }

    public function respond(Request $request, Review $review, RespondToReview $respond): JsonResponse|RedirectResponse
    {
        Gate::authorize('respond', $review);
        $data = $request->validate(['body' => ['required', 'string', 'min:2', 'max:'.config('community.reviews.response_max')]]);
        $respond->handle($request->user(), $review, $data['body']);

        return $this->done($request, 'Your response was saved.');
    }

    public function removeResponse(Request $request, Review $review, RespondToReview $respond): JsonResponse|RedirectResponse
    {
        Gate::authorize('respond', $review);
        $respond->remove($review);

        return $this->done($request, 'Your response was removed.');
    }

    private function done(Request $request, string $message, array $payload = [], int $status = 200): JsonResponse|RedirectResponse
    {
        if ($request->wantsJson()) {
            return response()->json(['message' => $message] + $payload, $status);
        }

        return back()->with('status', $message);
    }
}
