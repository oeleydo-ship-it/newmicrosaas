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
