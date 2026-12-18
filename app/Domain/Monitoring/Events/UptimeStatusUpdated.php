<?php

namespace App\Domain\Monitoring\Events;

use App\Support\Broadcasting\UserBroadcast;

/** A monitor finished a check: the owner's uptime page updates live. */
final class UptimeStatusUpdated extends UserBroadcast
{
    public function broadcastAs(): string
    {
        return 'uptime.checked';
    }
}
