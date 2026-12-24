# Deployment notes

## Search index settings (after every deploy that changes `config/scout.php`)
Meilisearch keeps filterable/sortable attributes as index settings, so push them and rebuild the index:

```
php artisan scout:sync-index-settings
php artisan scout:import "App\Domain\Catalog\Models\Product"
```

Task 12 added `weighted_rating` to the sortable attributes (the `rated` sort uses it). Until the settings are synced and the index is rebuilt, the `rated` sort on Meilisearch will error or ignore it, and indexed products lack `weighted_rating`.

## Scheduler and queues
`php artisan schedule:work` (or cron `schedule:run`) must run: nightly `community:reconcile-votes` (03:30) and `community:recalc-ratings` (03:45). Queue workers (Horizon) must run the debounced `ReindexProductVotes` job.

## Trending and top rated (Task 16)
Deploy steps, in order:

```
php artisan migrate                       # adds products.trending_score_{today,week,month,all}
php artisan scout:sync-index-settings     # trending_score_* become sortable, reviews_count filterable
php artisan ranking:recompute --now       # one-off backfill of the stored scores
php artisan scout:import "App\Domain\Catalog\Models\Product"   # documents now carry the scores
```

Until the index settings are synced and the index rebuilt, `/search?sort=trending` and `sort=rated` on Meilisearch will error (the search service then falls back to the database query) and indexed products lack the scores.

The scheduler queues `RecomputeTrending` every 10 minutes (`schedule:run` must be running, plus a Horizon worker on the `default` queue). Scores are recomputed for every Published product, written in batched UPDATEs, and a product is re-sent to Meilisearch only when a score moved by more than `ranking.reindex.min_abs_delta` / `min_rel_delta`; smaller drift is stored in PostgreSQL but not reindexed, so the index may lag by that tolerance. Weights live in `config/ranking.php`; override at runtime with Settings keys `ranking.weights.{votes,reviews,freshness,rating,abuse_penalty}`, `ranking.review_half_life_days` and `ranking.top_rated.min_reviews` (picked up on the next run; the home page is cached for 5 minutes).

## Categories and popular SaaS catalog (2026-12-18)
`php artisan migrate` runs two data migrations:

- `2026_12_18_000200_refresh_category_descriptions` adds the new categories (Invoicing, Email Marketing, Communication, HR & Payroll, Forms & Surveys, Security) and fills category descriptions that are empty or still the old one-line defaults. Descriptions an admin wrote are kept.
- `2026_12_18_000300_seed_popular_saas_products` adds ~75 well-known SaaS products (CRM, invoicing, project management, ...) with their official links, categories and curated alternatives. Listings that already exist (same slug or website URL) are left untouched.
- `2026_12_18_000400_seed_more_popular_saas_products` adds the second wave (`PopularSaasSeeder::CATALOG_EXTENDED`): ~175 more products in 39 groups in total (SEO, monitoring, AI coding, scheduling, databases, ...), 250 products overall. New products in an existing group become alternatives of that group's earlier products too; a same-named listing for a different website is never pulled into a group.

The product seed writes to the database first and then indexes the new products in Meilisearch. If Meilisearch was unreachable, a warning is logged and the deploy still succeeds; then run:

```
php artisan scout:import "App\Domain\Catalog\Models\Product"
```

Both seeders are idempotent and can be re-run any time: `php artisan db:seed --class=ProductionSeeder --force`.

## Free tools: Uptime Checker and SEO Checker
`/tools`, `/tools/uptime-checker` and `/tools/seo-checker` are public and linked from the "Tools" menu in the top navigation. Checks are JSON POSTs throttled per IP (`site-tools`: 10/minute, 200/day) and every outbound request goes through `SafeFetcher` (public addresses only). Results are cached per URL (uptime 30 s, SEO 10 min). The SEO check makes up to three requests (page, `robots.txt`, sitemap). No deploy step is needed beyond the normal build.

## Reverb (WebSockets) — live notifications, billing, uptime/SEO results and social-proof popups (2026-12-18)
Broadcasting runs on Laravel Reverb. Production needs:

1. `.env`: `BROADCAST_CONNECTION=reverb`, a random `REVERB_APP_KEY` / `REVERB_APP_SECRET`, `REVERB_APP_ID`.
   - `REVERB_HOST` / `REVERB_PORT` / `REVERB_SCHEME`: where the **app** publishes (e.g. `127.0.0.1`, `8080`, `http` on the same box).
   - `REVERB_PUBLIC_HOST` / `REVERB_PUBLIC_PORT` / `REVERB_PUBLIC_SCHEME`: where **browsers** connect, e.g. `newmicrosaas.com`, `443`, `https`. The embedded social-proof widget on makers' sites uses these too, so they must be public and on TLS.
   - `REVERB_SERVER_HOST=0.0.0.0`, `REVERB_SERVER_PORT=8080`.
2. A long-running process: `php artisan reverb:start` (supervisor/systemd, restart on deploy with `php artisan reverb:restart`).
3. The web server proxies WebSocket upgrades on `/app` and `/apps` to Reverb (nginx: `proxy_http_version 1.1; proxy_set_header Upgrade $http_upgrade; proxy_set_header Connection "Upgrade";`).
4. Queue workers (Horizon) running: broadcasts are queued.

If `BROADCAST_CONNECTION` is not `reverb`, everything still works: pages reload on their own actions and the widget re-polls `/sp/{key}/feed.json` every minute. The CSP `connect-src` automatically allows the public Reverb origin.

## Billing & plans, SEO audits, social proof (2026-12-18)
Migration `2026_12_18_000500_billing_seo_and_social_proof` runs with `php artisan migrate --force`.

- **Plans** (`config/monetization.php` → `subscription_plans` + `features`): Free, Starter $9, Pro $29 (`owner_pro`), Business $79. Owners pick a plan at `/dashboard/billing` (Stripe Checkout, `mode=subscription`); "Manage billing" opens the Stripe customer portal; cancel/resume sets `cancel_at_period_end`.
- **To start selling**: set `STRIPE_SECRET` and `STRIPE_WEBHOOK_SECRET`, enable monetization (Admin → Settings or `MONETIZATION_ENABLED=true`), and point a Stripe webhook at `https://YOUR_DOMAIN/webhooks/stripe` with `checkout.session.completed`, `customer.subscription.updated`, `customer.subscription.deleted`, `invoice.payment_failed`. Enable the customer portal in the Stripe dashboard. While monetization is off, every owner gets every feature.
- **SEO audits** (`/owner/seo`): manual audits per day by plan; scheduled re-audits via `seo:dispatch` (scheduler, every 15 min) with an in-app/email alert when the score drops 10+ points.
- **Social proof** (`/owner/social-proof`): 16 features, plan-gated server-side. Public endpoints `/sp/{key}.js`, `/sp/{key}/feed.json` (CORS `*`, cached 60 s) and `/sp/{key}/track` (CSRF-exempt beacon, throttled 60/min per IP). Activity older than 31 days is pruned daily.

## Server-side rendering (needed for SEO)
Without it crawlers that skip JavaScript get a plain fallback (`App\Support\Seo\PageFallback`): the page's own `<h1>`, main text and links, but not the full page. With it they get exactly what visitors see.

1. Node 22+ on the server. `npm ci && npm run build` builds the browser bundle and `bootstrap/ssr/ssr.js` (repeat on every deploy).
2. Keep the renderer running under supervisor/systemd as the site user: `php artisan inertia:start-ssr` (listens on 127.0.0.1:13714; do not expose the port).
3. `.env`: `INERTIA_SSR_ENABLED=true`, then `php artisan config:cache`.
4. On each deploy, after the build: `php artisan inertia:stop-ssr` (supervisor starts it again with the new bundle).

Check: `curl -s https://your-domain/ | grep -c "<h1"` prints 1 either way; `curl -s https://your-domain/ | grep -c data-server-fallback` prints 0 when the renderer answers and 1 when the fallback is in use.

## Response time
A warm home page needs about 100 ms of PHP. If even `/tools` takes over a second, the server is reloading the framework on each request: enable OPcache for PHP-FPM and run `php artisan optimize` on every deploy.

## robots.txt
`/robots.txt` is served by the app (rules plus the sitemap address, editable in Admin -> Settings). A web server rule that looks for a static file, or Cloudflare's managed robots.txt, can hide it. Check: `curl -s https://your-domain/robots.txt` must end with a `Sitemap:` line.

## Site Scan and the SEO Checker's browser
- `/tools/site-scan` runs on the queue (Horizon, `default`); reports are private to the user and deleted after `SITE_SCAN_KEEP_DAYS` (90). Limits: `SITE_SCAN_MAX_PAGES` (25), `SITE_SCAN_PER_DAY` (5), `SITE_SCAN_MAX_RENDERED_PAGES` (25), see `config/site_scan.php`. Needs `php artisan migrate`.
- Pages built with JavaScript are opened in the screenshot service (`POST /render`, docs/SCREENSHOTS.md). Rebuild that image when deploying this version. Without the service both tools still work and say that they read the HTML only.

## Blog automation
- Articles are planned, written and published by the scheduler and Horizon. Setup, the Supervisor example, timeouts and alerts: `docs/BLOG_AUTOMATION.md`. Needs `php artisan migrate`, then `php artisan horizon:terminate` so that Horizon starts the new `blog-*` supervisors.
- Horizon's process manager needs a stop time of at least 660 s (`stopwaitsecs` or `TimeoutStopSec`). Monitor `php artisan blog:health` from outside; it exits with an error code when the scheduler or workers have stopped.
