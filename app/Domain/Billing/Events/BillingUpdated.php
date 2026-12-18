<?php

namespace App\Domain\Billing\Events;

use App\Support\Broadcasting\UserBroadcast;

/** A user's subscription changed (checkout completed, canceled, renewed): their billing page reloads live. */
final class BillingUpdated extends UserBroadcast
{
    public function broadcastAs(): string
    {
        return 'billing.updated';
    }
}
