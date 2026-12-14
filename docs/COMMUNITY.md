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

## Reviews and ratings
- Tables: `reviews` (soft-deletes; `hidden_at/hidden_by/hidden_reason` for moderation; `owner_response*` columns hold the single owner response), `review_votes` (helpful votes), `review_reports`, `review_revisions` (the PREVIOUS content, written when an edit changes anything). One LIVE review per user and product: a partial unique index `where deleted_at is null`.
- Who may do what (`ReviewPolicy`): any verified user reviews a published product once; `products.owner_id` and `products.submitted_by` cannot review it (403); only the author edits/deletes (a moderator-hidden review can be neither edited nor deleted by its author, and still blocks a new review with 422; a self-deleted one does not); only `owner_id` may respond (`PUT/DELETE /reviews/{id}/response`); helpful votes and reports are not allowed on one's own review. Moderators/admins hide and unhide (`POST /admin/reviews/{id}/hide|unhide`, audited as `review.hidden` / `review.unhidden`; hiding resolves open reports).
- Endpoints: `POST /products/{slug}/reviews`, `PUT|DELETE /reviews/{id}`, `POST|DELETE /reviews/{id}/helpful` (idempotent, ON CONFLICT), `POST /reviews/{id}/report` (one per user and review). Limiters: `review-create` 10/hour per user and 30/hour per IP, `review` 60/min.
- Ratings: `RecalculateProductRating` runs in the same transaction as every create/edit/delete/hide/unhide and writes `rating_avg`, `reviews_count` and `weighted_rating = (m*C + n*avg)/(m+n)` with a raw UPDATE (no model events). Zero visible reviews store `null`/0 (so the page shows no rating and no AggregateRating). C = mean of all visible reviews of published products, `community.reviews.default_mean` (3.0) when there are none, cached `global_mean_ttl` seconds for readers and recomputed fresh by the recalc; m = `community.reviews.prior_weight` (5).
- C changes as reviews arrive but a product's `weighted_rating` is rewritten only when its own reviews change, so `php artisan community:recalc-ratings` (scheduled daily 03:45) re-applies C everywhere and repairs drifted aggregates.
- Freshness: after commit the home-feed cache is flushed and the debounced `ReindexProductVotes` job is queued, so the search `rated` sort (now ordered by the indexed `weighted_rating`, then `rating_avg`) lags by about 30s. Run `php artisan scout:sync-index-settings` once after deploying so Meilisearch knows `weighted_rating` is sortable, then reindex.
- Merging products moves reviews (`MergeProductReviews`): a user with live reviews on both keeps the newest, the other is soft-deleted; both products are recalculated.
- Page: `Pages/Products/partials/Reviews.tsx` (list paginated 10 per page as `reviews_page`, form with star input, helpful, report, owner response). The product page emits Product JSON-LD (`structured_data` prop); `aggregateRating` is only present when `reviews_count > 0`.
- Tests: `tests/Feature/Community/ReviewTest.php`, `tests/Unit/RatingCalculatorTest.php`, `tests/js/Reviews.test.tsx`.

## Bookmarks, profiles, notifications and account deletion
- **Bookmarks:** `POST|DELETE /products/{slug}/bookmark` (idempotent `INSERT ... ON CONFLICT DO NOTHING`, rate limited by `bookmark` 60/min). Only published products can be bookmarked; saved bookmarks can always be removed. Bookmarks are strictly private to the signed-in user (`/dashboard/bookmarks`), never shown on `/u/{username}`. Merging products transfers bookmarks (`MergeProductBookmarks`, deduplicated per user).
- **Public & private profiles:** Every account has a profile row with a lowercase unique `username` (`/u/{username}`, case-insensitive lookup). Public fields (display name, username, initial, join date) are always shown; when `is_public` is `false`, bio, website, and reviews list are hidden from guests and other users (only the owner and `admin`/`super_admin` see them, and `noindex,nofollow` is emitted). Account `name` and `email` are never exposed publicly (email is only shown to the owner and admins). Reviews always render the public display name (or username / `Member`, or `Deleted user` for anonymised reviews).
- **Notifications & preferences:** Every notification extends `DirectoryNotification` (`ShouldQueueAfterCommit`) and is sent through `Notifier::send($user, $notification, $subject)`. Deduplication is enforced at the database level via `notification_dedupes (user_id, type, subject)` inside the transaction. In-app (`database`) notifications are always created; `mail` is sent unless disabled in `notification_preferences` (`/dashboard/settings#notifications`). Dashboard inbox at `/dashboard/notifications` supports marking one or all notifications as read.
- **Account deletion (`DeleteUserAccount`):** Deleting an account anonymises all of the user's reviews (`user_id = null`, preserving ratings, text, owner responses, and product aggregates), removes their votes and helpful votes while keeping counters consistent, detaches owned products (`owner_id = null`), and removes bookmarks, notifications, dedupe keys, and profile.
- **Tests:** `tests/Feature/Community/{BookmarkTest,ProfileTest,NotificationTest}.php`, `tests/js/BookmarkButton.test.tsx`, `tests/e2e/workflow-{b-voting-bookmarks,c-reviews-profiles}.spec.ts`.

## Bookmarks, profiles, notifications and account deletion (Task 13)

### Public identity
- `PublicIdentity::name()` is the ONE name shown to other people (review author, profile heading, product owner row): the profile `display_name`, else the `username`. The account name (`users.name`) and the email are never public. A review whose author deleted their account reads "Deleted user".
- Review rows carry `author` plus `author_username` (the link to `/u/{username}`; null for deleted users).

### Public profile `/u/{username}`
- Always public: display name, `@username`, avatar (an initial: there is no image upload), join date. Lookup is case-insensitive; usernames are stored lowercase, unique, `^[a-z0-9][a-z0-9_]*$`, 3 to 30 characters (`config/community.php` > `profile`).
- Public unless the owner ticks "Private profile" (`profiles.is_public = false`): bio, website (http/https only) and the list of reviews (visible reviews of published products). A private profile shows only the always-public fields to guests and other members and is `noindex`.
- Owner and admins/super admins always see everything, plus the email. Moderators are not admins here. Bookmarks and notification settings are never part of this page.
- Settings (`/dashboard/settings`, same page as `/profile`): public profile form (`PUT /dashboard/settings/profile`), notification email switches, account name/email, password, account deletion. Accounts that predate profiles get a generated username on first visit (and the Task 13 migration backfills them).

### Bookmarks
- `POST|DELETE /products/{slug}/bookmark` (idempotent, `{bookmarked}`; guests 401; only published products can be added, any known product can be removed). `bookmarks` has a unique `(user_id, product_id)`; adding uses `INSERT ... ON CONFLICT DO NOTHING` (`SetBookmark`). Limiter `bookmark`: 60/min per user.
- Private: the only list is `/dashboard/bookmarks`, always scoped to the signed-in user. Cards and the product page carry `viewer_bookmarked` (`ViewerVotes`, two small queries per page).
- Merging products moves bookmarks (`MergeProductBookmarks`, one per user).

### Notifications
- Types are listed in `config/community.php` > `notifications.types`: `product_approved`, `product_rejected`, `review_received` (a review on a product you own, `products.owner_id`), `review_response` (the owner responded to your review).
- Every notification extends `DirectoryNotification` (queued after commit): the in-app `database` channel ALWAYS, `mail` only while the user's preference for that type is on (default on; `notification_preferences`, `NotificationPreferences`). The in-app list is `/dashboard/notifications` (mark one/all read).
- Send through `Notifier::send($user, $notification, $subject)`, never `$user->notify()`: it claims the dedupe key `(user, type, subject)` with `INSERT ... ON CONFLICT DO NOTHING` on the unique index of `notification_dedupes` in the caller's transaction, and only the call that inserted the key sends. Subjects: `product:{id}` (approved), `submission:{id}` (rejected), `review:{id}` (review received and owner response). So an edited response does not notify twice. A rolled back transaction releases the key.
- Limiter `dashboard-write`: 30/min per user for settings and read marks.
- `launch_comments` is NOT part of this task: Task 15 creates it together with launches.

### Account deletion (`DeleteUserAccount`, via `DELETE /profile` with the password)
| Data | What happens |
| --- | --- |
| Reviews (also hidden and self-deleted ones) | ANONYMISED: `user_id` set to NULL ("Deleted user"); rating, title, body and the owner response stay, so ratings need no recalculation |
| Product votes | deleted; `products.votes_count` recomputed from `product_votes` for each affected product (not decremented blindly) and the debounced search reindex queued |
| Helpful votes on reviews | deleted; `reviews.helpful_count` recomputed |
| Bookmarks, review reports filed by the user, notifications, notification preferences and dedupe keys, profile, roles | deleted |
| Submissions | deleted (existing behaviour: foreign key cascade) |
| `products.owner_id` / `submitted_by`, `hidden_by`, `owner_responder_id`, audit actors | set to NULL by the foreign keys (the product stays listed without an owner) |
Product rows are locked in ascending id order first, then review rows, the same order the review writers use.

### Tests
`tests/Feature/Community/{BookmarkTest,ProfileTest,NotificationTest}.php`, `tests/js/BookmarkButton.test.tsx`, and the Playwright workflows B and C (docs/E2E.md).
