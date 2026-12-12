<?php

namespace App\Http\Controllers;

use App\Domain\Submission\Actions\CreateSubmission;
use App\Domain\Submission\DuplicateDetector;
use App\Domain\Submission\DuplicateListing;
use App\Domain\Submission\Enums\SubmissionStatus;
use App\Domain\Submission\Models\Submission;
use App\Http\Requests\Submission\SubmitUrlRequest;
use App\Support\Security\UnsafeUrlException;
use App\Support\Security\UrlNormalizer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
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

        return redirect()->route('submissions.show', $submission);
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

    public function show(Submission $submission): Response
    {
        Gate::authorize('view', $submission);

        $job = $submission->extractionJobs()->latest('id')->first();

        return Inertia::render('Submissions/Show', [
            'submission' => [
                'id' => $submission->id,
                'submitted_url' => $submission->submitted_url, // rendered escaped by React only
                'domain' => $submission->domain,
                'status' => $submission->status->value,
                'created_at' => $submission->created_at?->toIso8601String(),
            ],
            'job' => $job ? [
                'stage' => $job->stage,
                'status' => $job->status,
                'attempts' => $job->attempts,
            ] : null,
            'statusText' => self::statusText($submission->status),
        ]);
    }

    /** Honest, user-safe status copy. Machine failure codes are never shown. */
    private static function statusText(SubmissionStatus $status): string
    {
        return match ($status) {
            SubmissionStatus::Queued => 'Your website is queued. Automatic analysis has not started yet.',
            SubmissionStatus::Processing => 'We are analyzing your website.',
            SubmissionStatus::Ready => 'Analysis is finished and your listing draft is ready to review.',
            SubmissionStatus::Failed => "We couldn't analyze this website automatically.",
            SubmissionStatus::Submitted => 'Submitted and waiting for review.',
            SubmissionStatus::Approved => 'Approved and listed.',
            SubmissionStatus::Rejected => 'This submission was not accepted.',
            SubmissionStatus::Cancelled => 'This submission was cancelled.',
        };
    }
}
