<?php

namespace App\Domain\SocialProof\Events;

use Illuminate\Broadcasting\Channel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * New activity for an embedded widget, pushed over Reverb on the PUBLIC channel social-proof.{public_key}.
 * The payload is exactly what the widget would show anyway (no ids of people, no emails).
 */
final class SocialProofActivity implements ShouldBroadcast
{
    use Dispatchable;

    /** @param array<string, mixed> $item */
    public function __construct(public readonly string $publicKey, public readonly array $item) {}

    public function broadcastOn(): array
    {
        return [new Channel('social-proof.'.$this->publicKey)];
    }

    public function broadcastAs(): string
    {
        return 'activity';
    }

    /** @return array<string, mixed> */
    public function broadcastWith(): array
    {
        return $this->item;
    }
}
