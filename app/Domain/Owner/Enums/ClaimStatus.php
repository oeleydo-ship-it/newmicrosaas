<?php

namespace App\Domain\Owner\Enums;

enum ClaimStatus: string
{
    case Pending = 'pending';
    case Verified = 'verified';
    case Rejected = 'rejected';
    case Expired = 'expired';
}
