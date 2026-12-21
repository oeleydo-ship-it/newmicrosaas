<?php

namespace App\Domain\Content\Enums;

/** Where one article stands, from its place in the calendar to publication. */
enum BlogScheduleStatus: string
{
    case Planned = 'planned';
    case Queued = 'queued';
    case Generating = 'generating';
    case Optimizing = 'optimizing';
    case AwaitingApproval = 'awaiting_approval';
    case Scheduled = 'scheduled';
    case Published = 'published';
    case Failed = 'failed';
    case Cancelled = 'cancelled';
    case Missed = 'missed';

    public function label(): string
    {
        return match ($this) {
            self::AwaitingApproval => 'Awaiting approval',
            default => ucfirst($this->value),
        };
    }

    /** @return list<string> an article is being produced right now */
    public static function inProgress(): array
    {
        return [self::Queued->value, self::Generating->value, self::Optimizing->value];
    }
}
