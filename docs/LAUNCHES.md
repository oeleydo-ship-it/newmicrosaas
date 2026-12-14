# Product Launches

Product launches are separate entities from product listings (`launches`, `launch_votes`, `launch_comments`, `launch_rankings`). Launch votes never modify `products.votes_count`.

## Statuses & scheduling
- Statuses (`App\Domain\Launch\Enums\LaunchStatus`): `draft`, `pending_approval`, `scheduled`, `live`, `ended`.
- `ScheduleLaunch::handle(User $owner, Product $product, array $data): Launch`:
  - Requires a verified email and `$product->owner_id === $owner->id` (403 otherwise).
  - Requires `$product->status === ProductStatus::Published` (422 otherwise).
  - Validates `launch_date` (`YYYY-MM-DD`) is today or later in the launch timezone (`platform_settings` key `launch_timezone`, falling back to `config('launch.timezone')`, default `America/Los_Angeles`).
  - Enforces one live launch per product per calendar day via a partial unique index `launches_product_date_live_unique (product_id, launch_date) where deleted_at is null`.
  - Computes UTC `scheduled_at` and `ends_at` from local calendar day boundaries (`LaunchSettings::dayBounds`) so 23-hour and 25-hour DST days map accurately.
  - Saves as `draft` when requested, `pending_approval` when `launch_require_approval` is enabled, or `scheduled` otherwise.

## Activation
- `ActivateScheduledLaunches::handle()` atomically transitions `scheduled` launches whose `scheduled_at <= now()` (and whose product is `published`) to `live`, setting `activated_at`. Running it repeatedly is idempotent (0 rows updated on repeat runs; `activated_at` is never overwritten).
- `ActivateScheduledLaunches::endExpired()` transitions `live` launches past `ends_at` to `ended`.
- Scheduled every minute via `php artisan launches:activate` in `routes/console.php` (`onOneServer()->withoutOverlapping()`).

## Routes & pages
- Public: `GET /launches` (`Pages/Launches/Index.tsx`, views `live | upcoming | past`), `GET /launches/{slug}` (`Pages/Launches/Show.tsx`).
- Owner (`auth`, `verified`): `GET /owner/launches`, `GET /owner/launches/create`, `POST /owner/launches`, `GET /owner/launches/{launch}/edit`, `PUT /owner/launches/{launch}`, `DELETE /owner/launches/{launch}` (`Pages/Owner/Launches/{Index,Create,Edit}.tsx`). Owners can edit or cancel `draft`, `pending_approval`, and `scheduled` launches, but not `live` or `ended` ones.

## Tests
- `tests/Feature/Launch/ScheduleTest.php`
- `tests/Feature/Launch/ActivationTest.php`
