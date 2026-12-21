<?php

namespace App\Http\Controllers;

use App\Domain\Catalog\Models\Category;
use App\Domain\Extraction\Models\ExtractionResult;
use App\Domain\Extraction\Schema\ListingSchema;
use App\Domain\Submission\Actions\SubmitForReview;
use App\Domain\Submission\Actions\UploadSubmissionAsset;
use App\Domain\Submission\DuplicateListing;
use App\Domain\Submission\Enums\SubmissionStatus;
use App\Domain\Submission\Models\Submission;
use App\Domain\Submission\Services\SubmissionAssets;
use App\Domain\Submission\Services\SubmissionPreview;
use App\Http\Requests\Submission\ListingEditRequest;
use App\Http\Requests\Submission\UploadAssetRequest;
use App\Policies\SubmissionPolicy;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** The editable preview of a READY submission, its image uploads, the submit-for-review action, and private asset streaming. */
class SubmissionPreviewController extends Controller
{
    public function show(Request $request, Submission $submission): Response|RedirectResponse
    {
        $this->owned($request, $submission);
        $editableStatuses = [
            SubmissionStatus::Ready,
            SubmissionStatus::Submitted,
            SubmissionStatus::Approved,
            SubmissionStatus::Rejected,
        ];
        if (! in_array($submission->status, $editableStatuses, true)) {
            return redirect()->route('submissions.progress', $submission);
        }

        $result = ExtractionResult::query()->where('submission_id', $submission->id)->first();
        $draft = SubmissionPreview::draft($result);

        $logoUrl = SubmissionAssets::url($submission, $result, 'logo');
        $screenshotUrl = SubmissionAssets::url($submission, $result, 'screenshot');

        // When editing an already-submitted, approved, or rejected submission, pre-fill from the latest product record.
        if ($submission->product_id !== null) {
            $product = \App\Domain\Catalog\Models\Product::withTrashed()
                ->with(['categories:id', 'tags:id,name', 'features', 'links', 'images'])
                ->find($submission->product_id);
            if ($product !== null) {
                $draft = [
                    'name' => (string) $product->name,
                    'tagline' => (string) ($product->tagline ?? ''),
                    'description' => (string) ($product->description ?? ''),
                    'categories' => $product->categories->pluck('id')->map(fn ($id) => (int) $id)->values()->all(),
                    'tags' => $product->tags->pluck('name')->values()->all(),
                    'features' => $product->features->sortBy('sort_order')->pluck('title')->values()->all(),
                    'pricing_model' => (string) ($product->pricing_model ?? 'unknown'),
                    'starting_price' => (string) ($product->starting_price ?? ''),
                    'affiliate_commission' => (string) ($product->affiliate_commission ?? ''),
                    'promo_code' => (string) ($product->promo_code ?? ''),
                    'promo_description' => (string) ($product->promo_description ?? ''),
                    'founders' => array_values(array_filter((array) ($product->founders ?? []))),
                    'tech_stack' => array_values(array_filter((array) ($product->tech_stack ?? []))),
                    'indie_tags' => array_values(array_filter((array) ($product->indie_tags ?? []))),
                    'alternatives_to' => array_values(array_filter((array) ($product->alternatives_to ?? []))),
                    'is_unique' => (bool) $product->is_unique,
                    'status_badges' => array_values(array_filter((array) ($product->status_badges ?? []))),
                    'links' => $product->links->map(fn ($l) => ['label' => (string) $l->label, 'url' => (string) $l->url])->values()->all(),
                ];
                $logoUrl ??= \App\Domain\Catalog\Presenters\ProductCardPresenter::logoUrl($product->logo_path);
                $firstImg = $product->images->sortBy('sort_order')->first();
                $screenshotUrl ??= \App\Domain\Catalog\Presenters\ProductCardPresenter::logoUrl($firstImg?->path);
            }
        }

        return Inertia::render('Submit/Preview', [
            'submission' => [
                'id' => $submission->id,
                'domain' => $submission->domain,
                'website_url' => $submission->normalized_url, // read-only on the page: the submission's URL, never an edit
                'status' => $submission->status->value,
                // First submission of a new listing: the deal/perk description is required (see ListingEditRequest).
                'recommend_deal' => $submission->product_id === null,
            ],
            'draft' => $draft,
            'provenance' => SubmissionPreview::provenance($result),
            'unmatched_categories' => SubmissionPreview::unmatchedCategories($result),
            'assets' => [
                'logo_url' => $logoUrl,
                'screenshot_url' => $screenshotUrl,
                'gallery' => SubmissionAssets::galleryUrls($submission, $result),
            ],
            'options' => [
                'categories' => Category::query()->orderBy('name')->get(['id', 'name']),
                'pricing' => ListingSchema::PRICING_MODELS,
            ],
            'uploads' => [
                'logo_max_bytes' => (int) config('submission.uploads.logo_max_kb') * 1024,
                'screenshot_max_bytes' => (int) config('submission.uploads.screenshot_max_kb') * 1024,
                'mimes' => array_values((array) config('submission.uploads.mimes')),
            ],
            'urls' => [
                'submit' => route('submissions.submit', $submission, false),
                'logo' => route('submissions.assets.upload', [$submission, 'logo'], false),
                'screenshot' => route('submissions.assets.upload', [$submission, 'screenshot'], false),
                'gallery' => route('submissions.assets.upload', [$submission, 'gallery'], false),
                'progress' => route('submissions.progress', $submission, false),
            ],
            'duplicate' => $request->session()->get('duplicate'),
        ]);
    }

    public function upload(UploadAssetRequest $request, Submission $submission, string $slot, UploadSubmissionAsset $upload): RedirectResponse|JsonResponse
    {
        $this->owned($request, $submission);
        $upload->handle($submission, $slot, $request->file('file'));

        if ($request->wantsJson()) {
            $result = ExtractionResult::query()->where('submission_id', $submission->id)->first();
            if ($slot === 'gallery') {
                return response()->json([
                    'gallery' => SubmissionAssets::galleryUrls($submission, $result),
                    'message' => 'Additional screenshot uploaded.',
                ]);
            }
            $url = SubmissionAssets::url($submission, $result, $slot);
            $sep = $url && str_contains($url, '?') ? '&' : '?';

            return response()->json([
                'url' => $url ? $url.$sep.'v='.time() : null,
                'message' => ($slot === 'logo' ? 'Logo' : 'Screenshot').' updated.',
            ]);
        }

        return redirect()->route('submissions.preview', $submission)
            ->with('toast', ['id' => Str::random(8), 'message' => ($slot === 'logo' ? 'Logo' : 'Screenshot').' updated.', 'variant' => 'success']);
    }

    public function deleteGallery(Request $request, Submission $submission, int $index, UploadSubmissionAsset $upload): RedirectResponse|JsonResponse
    {
        $this->owned($request, $submission);
        $upload->deleteGallery($submission, $index);

        if ($request->wantsJson()) {
            $result = ExtractionResult::query()->where('submission_id', $submission->id)->first();

            return response()->json([
                'gallery' => SubmissionAssets::galleryUrls($submission, $result),
                'message' => 'Screenshot removed.',
            ]);
        }

        return redirect()->route('submissions.preview', $submission);
    }

    public function submit(ListingEditRequest $request, Submission $submission, SubmitForReview $action): RedirectResponse|JsonResponse
    {
        $this->owned($request, $submission);

        try {
            $action->handle($submission, $request->validated());
        } catch (DuplicateListing $dup) {
            if ($request->wantsJson()) {
                return response()->json(['duplicate' => $dup->payload()], 409);
            }

            return redirect()->route('submissions.preview', $submission)->with('duplicate', $dup->payload());
        }

        if ($request->wantsJson()) {
            return response()->json(['status' => 'submitted']);
        }

        return redirect()->route('submissions.progress', $submission)
            ->with('toast', ['id' => Str::random(8), 'message' => 'Submitted for review. We will email you when a moderator decides.', 'variant' => 'success']);
    }

    /**
     * Streams a PRIVATE image of a submission. The submitter always (their own draft); moderators/admins only once it
     * has been submitted. Nobody else: 404. Never public, never cached by shared caches.
     */
    public function asset(Request $request, Submission $submission, string $slot): StreamedResponse|HttpResponse
    {
        $user = $request->user();
        $isOwner = SubmissionPolicy::ownedBy($user, $submission);
        $isReviewer = ! $isOwner
            && in_array($submission->status, [SubmissionStatus::Submitted, SubmissionStatus::Approved, SubmissionStatus::Rejected], true)
            && Gate::forUser($user)->allows('review', $submission);
        abort_unless($isOwner || $isReviewer, 404);

        $result = ExtractionResult::query()->where('submission_id', $submission->id)->first();
        $entry = SubmissionAssets::slot($result, $slot);
        abort_if($entry === null, 404);

        $disk = Storage::disk((string) config('screenshots.disk'));
        abort_unless($disk->exists($entry['path']), 404);

        $mime = (string) ($entry['mime'] ?? (str_ends_with(strtolower((string) $entry['path']), '.svg') ? 'image/svg+xml' : 'image/webp'));
        $isSvg = $mime === 'image/svg+xml';

        return $disk->response($entry['path'], null, [
            'Content-Type' => $mime,
            'Cache-Control' => 'private, max-age=300',
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => $isSvg ? "default-src 'none'; style-src 'unsafe-inline'; sandbox" : "default-src 'none'",
        ]);
    }

    /** Owner-only (super admins included). */
    private function owned(Request $request, Submission $submission): void
    {
        abort_unless(SubmissionPolicy::ownedBy($request->user(), $submission), 404);
    }
}
