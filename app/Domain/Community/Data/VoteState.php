<?php

namespace App\Domain\Community\Data;

/** The JSON contract of the vote endpoints is {voted, count}; `changed` is server-side only. */
final readonly class VoteState
{
    public function __construct(public bool $voted, public int $count, public bool $changed = false) {}

    /** @return array{voted: bool, count: int} */
    public function toArray(): array
    {
        return ['voted' => $this->voted, 'count' => $this->count];
    }
}
