<?php

namespace App\Domain\Tools\Events;

use App\Support\Broadcasting\UserBroadcast;

/** An SEO audit of one of the user's listings finished: the SEO page reloads live. */
final class SeoAuditCompleted extends UserBroadcast
{
    public function broadcastAs(): string
    {
        return 'seo.audited';
    }
}
