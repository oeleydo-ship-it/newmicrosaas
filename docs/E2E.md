# End-to-end test (Workflow A)

`tests/e2e/workflow-a-submission.spec.ts` drives a real browser through the whole submission flow: a verified member
submits a URL, watches extraction reach "ready", edits the name, submits for review; an admin approves it; the product
appears on `/` and `/products`. It runs against the local Docker dev stack.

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

The base URL defaults to `http://localhost:8010` (`FORWARD_APP_PORT`); override with `E2E_BASE_URL`. The spec first
runs `php artisan e2e:reset`, which deletes the products and submissions for the fixture host (local/testing only), so
it can be re-run. Passwords default to the DevSeeder ones; override with `E2E_MEMBER_PASSWORD` / `E2E_ADMIN_PASSWORD`.
