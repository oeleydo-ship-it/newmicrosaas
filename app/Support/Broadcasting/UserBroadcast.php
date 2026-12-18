<?php

namespace App\Support\Broadcasting;

use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * Base for small "something changed, refresh" events sent to one user's private channel. Payloads carry ids and
 * public summary fields only: the page reloads its own (authorized) data on receipt.
 */
abstract class UserBroadcast implements ShouldBroadcast
{
    use Dispatchable, InteractsWithSockets;

    /** @param array<string, scalar|null> $data */
    public function __construct(public readonly int $userId, public readonly array $data = []) {}

    public function broadcastOn(): array
    {
        return [new PrivateChannel('App.Models.User.'.$this->userId)];
    }

    abstract public function broadcastAs(): string;

    /** @return array<string, scalar|null> */
    public function broadcastWith(): array
    {
        return $this->data;
    }
}
