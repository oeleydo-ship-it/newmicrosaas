<?php

return [
    /*
     * Vote abuse signals. We FLAG accounts (insert into abuse_flags for moderators to review); we never block.
     *
     * An account is flagged when it adds MORE THAN `threshold` product votes within `window_seconds`.
     * The signal is per account only: many accounts behind one shared IP (office, campus, CGNAT) never flag by themselves.
     * Keep the threshold below the `vote` rate limit (60/min per user) or the flag could never trigger.
     * An account already flagged for the same kind within `flag_cooldown_seconds` is not flagged again.
     */
    'vote_burst' => [
        'threshold' => (int) env('COMMUNITY_VOTE_BURST_THRESHOLD', 15),
        'window_seconds' => (int) env('COMMUNITY_VOTE_BURST_WINDOW', 60),
        'flag_cooldown_seconds' => (int) env('COMMUNITY_VOTE_BURST_COOLDOWN', 3600),
    ],
];
