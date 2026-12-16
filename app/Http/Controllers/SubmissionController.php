<?php

namespace App\Http\Controllers;

use App\Domain\Submission\Actions\CancelSubmission;
use App\Domain\Submission\Actions\CreateSubmission;
use App\Domain\Submission\Actions\RetrySubmission;
use App\Domain\Catalog\Enums\ProductStatus;
use App\Domain\Submission\DuplicateDetector;
use App\Domain\Submission\DuplicateListing;
use App\Domain\Submission\Enums\SubmissionStatus;
use App\Domain\Submission\Models\Submission;
use App\Domain\Submission\Services\SubmissionStatusPresenter;
use App\Http\Requests\Submission\SubmitUrlRequest;
use App\Policies\SubmissionPolicy;
use App\Support\Security\UnsafeUrlException;
use App\Support\Security\UrlNormalizer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class SubmissionController extends Controller
{
    public function create(Request $request): Response
    {
        $user = $request->user();
        $mode = match (true) {
            $user === null => 'guest',
            ! $user->hasVerifiedEmail() => 'unverified',
            ! $user->can('products.submit') => 'forbidden',
            default => 'ready',
        };

        return Inertia::render('Submit/Index', [
            'mode' => $mode,
            'duplicate' => $request->session()->get('duplicate'),
            'example' => 'https://example.com',
        ]);
    }

    public function store(SubmitUrlRequest $request, CreateSubmission $create): JsonResponse|RedirectResponse
    {
        try {
            $submission = $create->handle($request->user(), $request->validated('url'));
        } catch (DuplicateListing $dup) {
            if ($request->wantsJson()) {
                return response()->json(['duplicate' => $dup->payload()], 409);
            }

            return redirect()->route('submit.create')->with('duplicate', $dup->payload());
        }

        return redirect()->route('submissions.progress', $submission);
    }

    /** Create a submission directly in Ready state for manual entry (skips AI & scraping). */
    public function storeManual(
        SubmitUrlRequest $request,
        UrlNormalizer $normalizer,
        DuplicateDetector $duplicates,
    ): JsonResponse|RedirectResponse {
        try {
            $normalized = $normalizer->normalize($request->validated('url'));
        } catch (UnsafeUrlException $e) {
            throw ValidationException::withMessages(['url' => $e->publicMessage()]);
        }

        if ($existing = $duplicates->find($normalized)) {
            $dup = new DuplicateListing($existing);
            if ($request->wantsJson()) {
                return response()->json(['duplicate' => $dup->payload()], 409);
            }

            return redirect()->route('submit.create')->with('duplicate', $dup->payload());
        }

        $submission = \Illuminate\Support\Facades\DB::transaction(function () use ($request, $normalized) {
            $submission = Submission::create([
                'user_id' => $request->user()->id,
                'submitted_url' => $request->validated('url'),
                'normalized_url' => $normalized->canonical,
                'domain' => $normalized->domain,
                'status' => SubmissionStatus::Ready,
                'attempts' => 0,
            ]);

            \App\Domain\Extraction\Models\ExtractionResult::create([
                'submission_id' => $submission->id,
                'data' => [
                    'listing' => [
                        'name' => ucfirst(explode('.', $normalized->domain)[0] ?? $normalized->domain),
                        'tagline' => '',
                        'short_description' => '',
                        'long_description' => '',
                        'tags' => [],
                        'features' => [],
                        'pricing_model' => 'unknown',
                    ],
                    'metadata' => ['social_links' => []],
                    'categories' => ['primary_slug' => null, 'secondary_slugs' => [], 'unmatched' => []],
                ],
                'confidence' => [],
                'sources' => [],
                'assets' => ['screenshots' => [], 'images' => [], 'chosen_logo' => null, 'skipped' => []],
            ]);

            return $submission;
        });

        return redirect()->route('submissions.preview', $submission);
    }

    /**
     * Guest preview: normalization + duplicate lookup only. No fetch, no DB write, no queue. Only PUBLISHED listings
     * are revealed; pending products and other users' submissions look exactly like a free URL.
     */
    public function analyze(SubmitUrlRequest $request, UrlNormalizer $normalizer, DuplicateDetector $duplicates): JsonResponse
    {
        try {
            $normalized = $normalizer->normalize($request->validated('url'));
        } catch (UnsafeUrlException $e) {
            throw ValidationException::withMessages(['url' => $e->publicMessage()]);
        }

        $product = $duplicates->find($normalized);
        if ($product !== null && ($listing = new DuplicateListing($product))->isPublished()) {
            return response()->json([
                'status' => 'duplicate',
                'normalized_url' => $normalized->canonical,
                'duplicate' => $listing->payload(),
            ]);
        }

        return response()->json([
            'status' => 'ok',
            'normalized_url' => $normalized->canonical,
            'message' => 'Looks good. Log in or create a free account to analyze and submit this website.',
            'login_url' => route('login'),
            'register_url' => route('register'),
        ]);
    }

    /** The signed-in user's own submissions (dashboard). */
    public function mine(Request $request): Response
    {
        $page = Submission::query()->with('product:id,name,slug,status')
            ->where('user_id', $request->user()->id)
            ->latest('id')->paginate(15)->withQueryString();

        $page->through(function (Submission $s) {
            $state = SubmissionStatusPresenter::present($s);

            return [
                'id' => $s->id,
                'domain' => $s->domain,
                'status' => $s->status->value,
                'stage_label' => $state['stage_label'],
                'created_at' => $s->created_at?->toIso8601String(),
                'can_retry' => $state['can_retry'],
                'can_cancel' => $state['can_cancel'],
                'preview_url' => $state['preview_url'],
                'progress_url' => route('submissions.progress', $s, false),
                'failure' => $state['failure']['message'] ?? null,
                'rejection_reason' => $s->status === SubmissionStatus::Rejected ? $s->rejection_reason : null,
                'product' => $this->publicProduct($s),
            ];
        });

        return Inertia::render('Dashboard/Submissions', ['submissions' => $page]);
    }

    /** The old placeholder page: everything lives on the progress page now. */
    public function show(Submission $submission): RedirectResponse
    {
        Gate::authorize('view', $submission);

        return redirect()->route('submissions.progress', $submission);
    }

    public function progress(Submission $submission): Response
    {
        Gate::authorize('view', $submission);

        return Inertia::render('Submit/Progress', [
            'submission' => [
                'id' => $submission->id,
                'submitted_url' => $submission->submitted_url, // rendered escaped by React only
                'domain' => $submission->domain,
                'created_at' => $submission->created_at?->toIso8601String(),
            ],
            'initial' => SubmissionStatusPresenter::present($submission),
            'statusUrl' => route('submissions.status', $submission, false),
            'product' => $this->publicProduct($submission),
            'rejection_reason' => $submission->status === SubmissionStatus::Rejected ? $submission->rejection_reason : null,
        ]);
    }

    /** Polled every 2s by the progress page. Tiny, uncached, and the only thing the submitter can learn about the job. */
    public function status(Submission $submission): JsonResponse
    {
        Gate::authorize('view', $submission);

        return response()->json(SubmissionStatusPresenter::present($submission))
            ->header('Cache-Control', 'no-store, private');
    }

    public function retry(Request $request, Submission $submission, RetrySubmission $retry): RedirectResponse|JsonResponse
    {
        $this->owned($request, $submission);

        try {
            $fresh = $retry->handle($request->user(), $submission);
        } catch (DuplicateListing $dup) {
            return $this->failed($request, $submission, $dup->publicMessage());
        }

        return $this->done($request, $fresh, 'Trying again. We will keep this page up to date.');
    }

    public function cancel(Request $request, Submission $submission, CancelSubmission $cancel): RedirectResponse|JsonResponse
    {
        $this->owned($request, $submission);
        $fresh = $cancel->handle($submission);

        return $this->done($request, $fresh, 'Submission cancelled.');
    }

    /** Switch a failed (or stuck) submission to manual editing on the preview page without losing captured assets. */
    public function manual(Request $request, Submission $submission): RedirectResponse
    {
        $this->owned($request, $submission);

        if (! in_array($submission->status, [SubmissionStatus::Failed, SubmissionStatus::Queued, SubmissionStatus::Processing, SubmissionStatus::Ready], true)) {
            return redirect()->route('submissions.progress', $submission);
        }

        \Illuminate\Support\Facades\DB::transaction(function () use ($submission) {
            $submission->forceFill([
                'status' => SubmissionStatus::Ready,
                'failure_reason' => null,
            ])->save();

            \App\Domain\Extraction\Models\ExtractionResult::firstOrCreate(
                ['submission_id' => $submission->id],
                [
                    'data' => [
                        'listing' => [
                            'name' => ucfirst(explode('.', $submission->domain)[0] ?? $submission->domain),
                            'tagline' => '',
                            'short_description' => '',
                            'long_description' => '',
                            'tags' => [],
                            'features' => [],
                            'pricing_model' => 'unknown',
                        ],
                        'metadata' => ['social_links' => []],
                        'categories' => ['primary_slug' => null, 'secondary_slugs' => [], 'unmatched' => []],
                    ],
                    'confidence' => [],
                    'sources' => [],
                    'assets' => ['screenshots' => [], 'images' => [], 'chosen_logo' => null, 'skipped' => []],
                ],
            );
        });

        return redirect()->route('submissions.preview', $submission);
    }

    /** Owner-only (super admins included: Gate::before would let them through every ability). */
    private function owned(Request $request, Submission $submission): void
    {
        abort_unless(SubmissionPolicy::ownedBy($request->user(), $submission), 404);
    }

    private function done(Request $request, Submission $submission, string $message): RedirectResponse|JsonResponse
    {
        if ($request->wantsJson()) {
            return response()->json(SubmissionStatusPresenter::present($submission));
        }

        return redirect()->route('submissions.progress', $submission)
            ->with('toast', ['id' => Str::random(8), 'message' => $message, 'variant' => 'success']);
    }

    private function failed(Request $request, Submission $submission, string $message): RedirectResponse|JsonResponse
    {
        if ($request->wantsJson()) {
            return response()->json(['message' => $message], 409);
        }

        return redirect()->route('submissions.progress', $submission)
            ->with('toast', ['id' => Str::random(8), 'message' => $message, 'variant' => 'destructive']);
    }

    /** @return array{name: string, url: string}|null Only a published product is public; nothing else is linked. */
    private function publicProduct(Submission $submission): ?array
    {
        $product = $submission->product;
        if ($product === null || $product->status !== ProductStatus::Published || $product->trashed()) {
            return null;
        }

        return ['name' => $product->name, 'url' => '/products/'.$product->slug];
    }
}
