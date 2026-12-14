<?php

namespace App\Domain\Launch\Enums;

enum LaunchStatus: string
{
    case Draft = 'draft';
    case PendingApproval = 'pending_approval';
    case Scheduled = 'scheduled';
    case Live = 'live';
    case Ended = 'ended';

    public function isPublic(): bool
    {
        return in_array($this, [self::Scheduled, self::Live, self::Ended], true);
    }

    public function isEditableByOwner(): bool
    {
        return in_array($this, [self::Draft, self::PendingApproval, self::Scheduled], true);
    }
}
