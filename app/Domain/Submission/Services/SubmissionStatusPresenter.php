<?php

namespace App\Domain\Submission\Services;

use App\Domain\Extraction\Services\FailureMessages;
use App\Domain\Submission\Enums\SubmissionStatus;
use App\Domain\Submission\Models\Submission;

/**
 * The ONE place that decides what the submitter may learn about a submission's progress. Used by the polled status
 * endpoint and the progress page's initial props. Output is deliberately tiny: no ids of other records, no tokens or
 * cost, no stored error text (messages come from the machine code via FailureMessages::messageFor).
 */
class SubmissionStatusPresenter
{
    /** key => label, in pipeline order (ExtractionPipeline writes each stage BEFORE its work starts). */
    public const STAGES = [
        'validating' => 'Checking the address',
        'fetching' => 'Reading the website',
        'analyzing' => 'Analyzing the page',
        'capturing' => 'Capturing the logo and screenshots',
        'generating' => 'Writing your listing',
        'preparing' => 'Preparing the preview',
    ];

    /**
     * @return array{status: string, stage: string, stage_label: string, stages: list<array{key: string, label: string, state: string}>, failure: array{code: string, message: string}|null, can_retry: bool, can_edit: bool, can_cancel: bool, preview_url: string|null}
     */
    public static function present(Submission $submission): array
    {
        $job = $submission->extractionJobs()->latest('id')->first(['id', 'stage', 'failed_stage']);
        $status = $submission->status;
        $stage = $job?->stage ?? 'queued';

        return [
            'status' => $status->value,
            'stage' => $stage,
            'stage_label' => self::stageLabel($status, $stage),
            'stages' => self::stages($status, $stage, $job?->failed_stage),
            'failure' => $status === SubmissionStatus::Failed
                ? ['code' => (string) ($submission->failure_reason ?? 'extraction_failed'), 'message' => FailureMessages::messageFor($submission->failure_reason)]
                : null,
            'can_retry' => $status === SubmissionStatus::Failed && FailureMessages::isRetryable($submission->failure_reason),
            'can_edit' => in_array($status, [SubmissionStatus::Ready, SubmissionStatus::Submitted, SubmissionStatus::Approved, SubmissionStatus::Rejected], true),
            'can_cancel' => in_array($status, [SubmissionStatus::Queued, SubmissionStatus::Processing, SubmissionStatus::Ready, SubmissionStatus::Failed], true),
            'preview_url' => in_array($status, [SubmissionStatus::Ready, SubmissionStatus::Submitted, SubmissionStatus::Approved, SubmissionStatus::Rejected], true)
                ? "/submissions/{$submission->id}/preview"
                : null,
        ];
    }

    private static function stageLabel(SubmissionStatus $status, string $stage): string
    {
        return match ($status) {
            SubmissionStatus::Queued => 'Waiting in the queue',
            SubmissionStatus::Processing => self::STAGES[$stage] ?? 'Working on it',
            SubmissionStatus::Ready => 'Your listing draft is ready',
            SubmissionStatus::Failed => 'Analysis stopped',
            SubmissionStatus::Submitted => 'Submitted for review',
            SubmissionStatus::Approved => 'Approved and listed',
            SubmissionStatus::Rejected => 'Not accepted',
            SubmissionStatus::Cancelled => 'Cancelled',
        };
    }

    /** @return list<array{key: string, label: string, state: string}> */
    private static function stages(SubmissionStatus $status, string $stage, ?string $failedStage): array
    {
        $keys = array_keys(self::STAGES);
        $out = [];
        foreach ($keys as $i => $key) {
            $state = match ($status) {
                SubmissionStatus::Ready, SubmissionStatus::Submitted, SubmissionStatus::Approved, SubmissionStatus::Rejected => 'done',
                SubmissionStatus::Processing => self::processingState($keys, $i, $stage),
                SubmissionStatus::Failed => self::failedState($keys, $i, $failedStage),
                // Queued and Cancelled: never claim progress we cannot vouch for.
                default => 'pending',
            };
            $out[] = ['key' => $key, 'label' => self::STAGES[$key], 'state' => $state];
        }

        return $out;
    }

    /** @param list<string> $keys */
    private static function processingState(array $keys, int $i, string $stage): string
    {
        $current = array_search($stage, $keys, true);
        if ($current === false) {
            return 'pending'; // 'queued' (a retry that has not started) or an unknown value
        }

        return $i < $current ? 'done' : ($i === $current ? 'current' : 'pending');
    }

    /** @param list<string> $keys */
    private static function failedState(array $keys, int $i, ?string $failedStage): string
    {
        $failed = $failedStage === null ? false : array_search($failedStage, $keys, true);
        if ($failed === false) {
            return 'pending'; // we do not know where it stopped: claim nothing
        }

        return $i < $failed ? 'done' : ($i === $failed ? 'failed' : 'pending');
    }
}
