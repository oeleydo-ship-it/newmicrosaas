<?php

namespace App\Http\Controllers\Admin;

use App\Domain\Admin\Models\AuditLog;
use App\Domain\Extraction\Jobs\RunExtraction;
use App\Domain\Extraction\Models\ExtractionJob;
use App\Domain\Submission\Enums\SubmissionStatus;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

/** Admin monitoring & safe retry for failed extraction jobs. */
class ExtractionJobController extends Controller
{
    public function index(): Response
    {
        $jobs = ExtractionJob::query()
            ->with('submission:id,url,status')
            ->latest('id')
            ->paginate(25)
            ->through(fn (ExtractionJob $j) => [
                'id' => $j->id,
                'submission_id' => $j->submission_id,
                'url' => $j->submission?->url,
                'status' => $j->status,
                'stage' => $j->stage,
                'failed_stage' => $j->failed_stage,
                'attempts' => $j->attempts,
                'error_code' => $j->error_code,
                'error_message' => $j->error_message,
                'ai_tokens_in' => $j->ai_tokens_in,
                'ai_tokens_out' => $j->ai_tokens_out,
                'ai_cost_micros' => $j->ai_cost_micros,
                'created_at' => $j->created_at?->toIso8601String(),
                'finished_at' => $j->finished_at?->toIso8601String(),
            ]);

        return Inertia::render('Admin/ExtractionJobs', ['jobs' => $jobs]);
    }

    /** Safe retry: strictly allowed ONLY when ExtractionJob::status === 'failed'. */
    public function retry(Request $request, ExtractionJob $job): RedirectResponse|JsonResponse
    {
        if ($job->status !== 'failed') {
            $msg = 'Only failed extraction jobs can be retried.';

            return $request->expectsJson()
                ? response()->json(['message' => $msg], 422)
                : back()->withErrors(['job' => $msg]);
        }

        DB::transaction(function () use ($request, $job) {
            $job->forceFill([
                'status' => 'queued',
                'error_code' => null,
                'error_message' => null,
                'finished_at' => null,
            ])->save();

            if ($job->submission !== null) {
                $job->submission->forceFill(['status' => SubmissionStatus::Queued])->save();
            }

            AuditLog::record($request->user(), 'extraction_job.retried', $job, [
                'submission_id' => $job->submission_id,
            ]);
        });

        RunExtraction::dispatch($job->submission_id);

        if ($request->expectsJson()) {
            return response()->json(['retried' => true, 'status' => 'queued']);
        }

        return back()->with('toast', ['id' => uniqid('t', true), 'message' => "Extraction job #{$job->id} re-queued.", 'variant' => 'success']);
    }
}
