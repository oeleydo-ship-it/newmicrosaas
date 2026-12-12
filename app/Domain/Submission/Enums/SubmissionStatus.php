<?php

namespace App\Domain\Submission\Enums;

enum SubmissionStatus: string
{
    case Queued = 'queued';
    case Processing = 'processing';
    case Ready = 'ready';
    case Failed = 'failed';
    case Submitted = 'submitted';
    case Approved = 'approved';
    case Rejected = 'rejected';
    case Cancelled = 'cancelled';

    /** Statuses that count toward the per-user cap and the one-active-per-URL unique index. */
    public const ACTIVE = ['queued', 'processing', 'ready'];

    public function isActive(): bool
    {
        return in_array($this->value, self::ACTIVE, true);
    }
}
