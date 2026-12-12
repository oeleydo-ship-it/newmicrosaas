# Search (Laravel Scout + Meilisearch)

## Behaviour

- Only `Published`, non-deleted products are indexed (`Product::shouldBeSearchable()`). Unpublishing, suspending or soft-deleting removes the document; restoring/publishing adds it back.
- Document (`Product::toSearchableArray()`): id, name, tagline, description excerpt (1000 chars, tags stripped), category names + slugs, tag names + slugs, feature titles, pricing_model, product_type, rating_avg, votes_count, published_at (unix timestamp).
- Searchable attribute order (relevance): name, tagline, categories, tags, features, description.
- Re-indexing happens automatically on product save/delete/restore, on `Product::syncCategories/attachCategory/detachCategory/syncTags/attachTag/detachTag`, on feature create/update/delete and on category/tag rename. **Always use these wrappers** instead of `categories()->sync()` / `tags()->sync()`.
- Indexing runs on the queue when `SCOUT_QUEUE=true` (default outside tests).

**Status changes:** never change `status` (or soft-delete) through mass query-builder updates (`Product::where(...)->update(...)`); they fire no model events and leave the index stale. Load the models, or call `reindex()`/`unsearchable()` explicitly. As a safety net, results are always re-checked against the database (Published, not trashed) and the engine filter includes `status = published`.

**Totals:** stale hits on other pages are not subtracted, so totals can be slightly overstated until the index catches up.

**Mass deletes:** mass Category/Tag deletes (`Category::where(...)->delete()`) skip observers and need an explicit reindex of the affected products.

**Deploy ordering:** the engine filter includes `status = published`. After deploying this (or any change to filterable attributes) run `scout:sync-index-settings` and `scout:import` BEFORE sending traffic; otherwise documents lack `status` or the attribute is not filterable and /search returns zero results with no degraded flag.

## Operating it

```bash
php artisan scout:sync-index-settings   # apply config/scout.php `meilisearch.index-settings` (filterable/sortable/typo tolerance/max 1200 hits)
php artisan scout:import "App\Domain\Catalog\Models\Product"   # (re)build the index
php artisan scout:flush  "App\Domain\Catalog\Models\Product"
```

Run `sync-index-settings` once per environment (and after changing the settings in config), then `scout:import`.

## Endpoints

| Route | Notes |
|---|---|
| `GET /search?q=&category=&tag=&pricing=&type=&min_rating=&sort=&page=` | Inertia `Search` page. `sort`: relevance (default), recent, popular, rated, trending. Throttle 30/min. |
| `GET /search/suggest?q=` | JSON `{suggestions: [...]}`, max 8, `q` shorter than 2 chars returns `[]`. Throttle 60/min. |
| `GET /search/recent`, `DELETE /search/recent` | Auth only. Last 8 distinct searches / forget them. |

## Safe query handling (decisions)

- `q` is control-char stripped, whitespace-collapsed and **truncated** to 100 characters (not a 422).
- Filters use `ProductDirectoryQuery::normalizeFilters` (same whitelist as `/products`). Category/tag slugs are re-resolved against the database, so Meilisearch filter expressions only ever contain enum values, an integer 1-5 or an existing slug; an unknown slug yields no results.
- Page is capped at 50, 24 per page (1200 hits max, also set as Meilisearch `maxTotalHits`).
- If the engine throws (e.g. Meilisearch down) `/search` logs a warning and serves the Postgres `ILIKE` directory query (name/tagline only, `degraded: true` prop); suggestions return an empty list.
- Highlighting is returned as `[start, end)` ranges (UTF-16 offsets) plus the plain text; the client renders `<mark>` elements. No HTML from the server.

## Logging

`search_logs` (user_id nullable, query_normalized, results_count, created_at; no IP). Logged: `/search` page 1 with `q` of 2+ chars. Not logged: suggest, other pages. "Popular" = top queries of the last 30 days with results (cached 10 minutes), used only when there are at least 5 distinct terms; otherwise static defaults. "Clear recent searches" nulls `user_id` on the user's rows (the anonymous rows keep feeding popular terms). Retention/pruning is a later task.
