# Community: product upvotes and abuse signals

- `POST /products/{slug}/vote` sets the vote, `DELETE` removes it. Both are idempotent and return `{voted, count}`. Guests get 401 (JSON) or a redirect to login; only published products are votable (others 404).
- `product_votes` has a unique `(user_id, product_id)`. `ToggleProductVote` uses `INSERT ... ON CONFLICT DO NOTHING` and updates `products.votes_count` only when a row really changed, in the same transaction.
- `php artisan community:reconcile-votes` recomputes `votes_count` from `product_votes`; it is scheduled daily at 03:30 (needs `schedule:run` / `schedule:work`).
- Merging products moves votes (`MergeProductVotes`, de-duplicated per user, counts recomputed).
- Search freshness: a vote that changes a row queues `ReindexProductVotes` (after commit, delayed 30s, unique per product until it starts), so a burst yields one job and the Meilisearch popular/trending/rated sorts lag votes by about 30s plus queue latency. The nightly reconcile queues the same job for every product whose count it corrected. The index is never called inside the HTTP request. Product pages, directory and search overlay the live `votes_count` from the database, so the cached home feed (up to 5 min old) and the index never show a stale number.
- Rate limit `vote`: 60/min per user and 600/min per IP.

## Abuse flags (flag, never block)
An account that adds more than `COMMUNITY_VOTE_BURST_THRESHOLD` (default 15) votes within `COMMUNITY_VOTE_BURST_WINDOW` seconds (default 60) gets a row in `abuse_flags` (`kind = vote_burst`, details with the counts, the IP as context). The same account is not flagged again within `COMMUNITY_VOTE_BURST_COOLDOWN` seconds (default 3600). IPs are never counted, so many accounts behind one shared IP do not flag by themselves. Keep the threshold below the 60/min limit. Config: `config/community.php`. A moderation screen for flags is not part of this task.

## Tests
PHP: `tests/Feature/Community/ProductVoteTest.php` (includes a real 20-process concurrency test via `tests/Support/vote_request.php`). JS: `npm run test:js` (Vitest, `tests/js`).
