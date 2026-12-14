# End-to-end tests (Workflows A–D)

- **Workflow A (`tests/e2e/workflow-a-submission.spec.ts`):** a verified member submits a URL, watches extraction reach "ready", edits the name, submits for review; an admin approves it; the product appears on `/` and `/products`.
- **Workflow B (`tests/e2e/workflow-b-voting-bookmarks.spec.ts`):** a member upvotes a published product, verifies persistence across reload, toggles it off, bookmarks the product, sees it in `/dashboard/bookmarks`, verifies another user cannot see the bookmark, and removes it.
- **Workflow C (`tests/e2e/workflow-c-reviews-profiles.spec.ts`):** a member posts a 5-star review on an owned product; the owner receives an in-app notification and posts an owner response; the member receives the response notification, marks notifications read, updates their public profile, verifies `/u/{username}` as a guest, then toggles the profile to private and verifies bio/reviews are hidden from guests.
- **Workflow D (`tests/e2e/workflow-d-launch.spec.ts`):** a verified owner schedules a launch; `launches:activate` flips it to live; a member upvotes the launch and posts a comment; the owner replies; `launches:finalize-daily` writes the immutable ranking snapshot; a guest sees the finalized award badge and fetches `GET /badges/{launch}.svg` (200 `image/svg+xml`).

All specs run against the local Docker dev stack. Workflows B, C, and D seed their fixture via `php artisan e2e:seed-community` (`owner@example.test` / `E2E_OWNER_PASSWORD`, product slug `e2e-community-product`).

## One-time setup

1. `.env` (local only):
   ```
   E2E_ALLOW_HOSTS=fixture.e2e.example.com   # see docs/SECURITY-SSRF.md, "E2E allow-list"
   AI_DRIVER=fake
   SCREENSHOT_DRIVER=null
   ```
2. `docker compose --profile e2e up -d` (adds the `e2e-fixture` nginx serving `tests/fixtures/sites` as
   `http://fixture.e2e.example.com/`; the app and queue containers pick up `E2E_ALLOW_HOSTS`). The queue worker
   (Horizon) must be running.
3. `docker compose exec app php artisan db:seed --class=DevSeeder` (adds `member@example.test` next to
   `superadmin@example.test`; the submitter and the approver must be different people).
4. `npm install` on the host, then `npx playwright install chromium`.
5. Build the assets: `docker compose exec node npm run build`, and make sure the Vite dev server is not running
   (`public/hot` must not exist; the dev server advertises `http://0.0.0.0:5173`, which Chromium cannot reach).

## Run

```
npm run test:e2e
```

The base URL defaults to `http://localhost:8010` (`FORWARD_APP_PORT`); override with `E2E_BASE_URL`. Workflow A first
runs `php artisan e2e:reset`, which deletes the products and submissions for the fixture host (local/testing only), so
it can be re-run; Workflows B and C run `php artisan e2e:seed-community`. Passwords default to the DevSeeder ones;
override with `E2E_MEMBER_PASSWORD` / `E2E_OWNER_PASSWORD` / `E2E_ADMIN_PASSWORD`.
