# Admin: products, categories, tags

Routes live under `/admin` (route group guarded by `role:` middleware; a policy is the inner guard, enforced with `$this->authorize` in controllers and `authorize()` in the FormRequests so a forbidden user gets 403 before validation).

## Authorization matrix

Super Admin passes every gate (`Gate::before`). Guests are redirected to login; `user` and `product_owner` get 403 everywhere in this table.

| Capability | Moderator | Admin | Super Admin |
|---|---|---|---|
| List / view products (`GET /admin/products`) | yes | yes | yes |
| Approve / reject / suspend / unsuspend a product | yes | yes | yes |
| Create product, edit product | no | yes | yes |
| Feature / unfeature product | no | yes | yes |
| Merge duplicate products | no | yes | yes |
| Create / edit / reorder / delete categories | no | yes | yes |
| Create / rename / delete tags | no | yes | yes |
| Hard-delete a product | not implemented (soft delete only happens through merge) | | |

Policies: `ProductPolicy`, `CategoryPolicy`, `TagPolicy` (registered in `AppServiceProvider`). The product list returns a `can` object (`create`, `update`, `feature`, `merge`, `moderate`) so the UI only shows what the user may do; the server is still authoritative. Re-running extraction and ownership management are not here (Task 9 / later).

## Product status transitions

Every status action locks the row (`lockForUpdate`), checks the transition, changes status through a model `save()` (so Scout reindexing/removal and the HomeFeed cache flush fire - never a mass update), and writes an `audit_logs` row (`actor`, `action`, `subject`, `meta` with `from`/`to` and `reason`) in the **same transaction**. An invalid transition raises a `ValidationException` on `status` (302 back with errors, or 422 JSON), never a 500.

| Action (audit action) | Allowed from | Result | Reason |
|---|---|---|---|
| `ApproveProduct` (`product.approved`) | Draft, Pending | Published (sets `published_at` if empty) | - |
| `RejectProduct` (`product.rejected`) | Pending | Rejected | required, max 1000 |
| `SuspendProduct` (`product.suspended`) | Published | Suspended (removed from search) | required, max 1000 |
| `UnsuspendProduct` (`product.unsuspended`) | Suspended | Published | - |
| `FeatureProduct` / `UnfeatureProduct` (`product.featured` / `product.unfeatured`) | Published (feature); any featured (unfeature) | `is_featured` + `featured_at` | - |

A Suspended product cannot be approved directly (unsuspend it). Rejected -> Pending only happens by edit/resubmit by the submitter (submission flow, later task); admin editing never changes status. The `FROM` constants on each action class are the source of truth.

## Product create/edit

`ProductRequest` validates both (the Zod schema in `resources/js/Pages/Admin/Products/schema.ts` mirrors it): name, slug (pattern `^[a-z0-9]+(-[a-z0-9]+)*$`, unique including soft-deleted rows, ignoring itself), tagline (short), description (long), `website_url` (http/https only via `ProductCardPresenter::safeUrl`), pricing model, product type, categories, tags, features. `status` is accepted on create only (`draft` or `published`) and ignored on update. Changing the slug of an existing product records a redirect from the old URL. `owner_id` stays null for admin-created products (no submitter column exists yet).

Slug creation is check-then-insert, so create actions run inside `SlugRetry::run()` (max 3 attempts, regenerating the slug each time; an explicitly supplied slug fails at once with a validation error on `slug`).

## Merging duplicates

`MergeProducts::handle($actor, $keep, $drop)` runs in one transaction with both rows locked (`lockForUpdate`, ordered by id). It refuses `keep == drop`, soft-deleted products, and (rule) a **Published drop merged into a keep that is not Published** (validation error on `keep_slug`, since the old URL would 404 and the product would leave search). A non-published drop may go into any non-trashed keep. The merge dialog previews the resolved keep product (`GET /admin/products/lookup?slug=`, admin only) and disables Merge until it is valid. It then:

1. runs every mover in `MergeProducts::relations()`; built in: tags and categories (union, via the reindexing wrappers), features (dedupe by title, case-insensitive), images (dedupe by path), links (dedupe by URL);
2. fills keep's **empty** `tagline`/`description`/`website_url`/`logo_path` from drop (never overwrites);
3. records `redirects`: `/products/{drop-slug}` -> `/products/{keep-slug}` (301) via `Redirect::point()`, which also repoints every existing redirect that targeted the drop path (so chains stay flat), reuses an existing row for the drop path, and removes would-be self-loops (the same flattening runs on a slug rename);
4. soft-deletes drop (its slug stays reserved by the plain unique index; Scout removes it from the index);
5. writes `product.merged` (subject keep) and `product.merged_away` (subject drop) audit rows; flushes the HomeFeed.

**Registry for later tasks.** Tables for votes, reviews, bookmarks etc. do not exist yet. When Tasks 11, 12, 13, 19 add product-owned data they must register a mover so merges move it too:

```php
MergeProducts::register('votes', function (Product $keep, Product $drop): void {
    // move/merge rows inside the merge transaction; throw to abort the whole merge
});
```

(Register in a service provider's `boot()`.) `MergeProducts::flushRegistered()` exists for tests.

## Redirects

Table `redirects` (`from_path` unique, `to_path`, `status_code` default 301, `created_at`). The lookup runs from the `NotFoundHttpException` render callback in `bootstrap/app.php` (`Redirect::responseFor`), so it only fires for **GET requests that are about to 404** (including URLs no route matches) and normal requests never touch the table. Only paths up to 255 characters starting with a prefix in `config/redirects.php` (default `/products/`, `/categories/`) are looked up at all (anything else costs zero cache/DB work). One cache key per path: hits 300 s, misses 60 s (`Redirect::record()`/`point()` clear keys). Chains are followed for at most 3 hops; a loop or longer chain leaves the original 404. `to_path` must be a local path: starts with exactly one `/`, no backslash, no control characters (checked on write by `Redirect::record()` and again on read), so a redirect can never send users off-site. Only 301/302 are honoured. The query string is preserved. A redirect admin UI arrives in Task 22.

## Categories and tags

Categories: tree (parent/child), description, icon (lucide name from the whitelist `CategoryIcons::ALL`, mirrored in `resources/js/lib/categoryIcons.tsx`), `seo_title`, `seo_description`, slug, ordering (`sort_order`, moved with up/down buttons; siblings are renumbered first so equal values cannot make a move a no-op). A parent cannot be the category itself or a descendant (cycle check). Delete is refused while the category has subcategories, or has products unless `reassign_to` names another category (products are moved through `attachCategory`, so the index stays correct).

Tags: list/search, create, rename (slug is kept so URLs stay stable), delete (detaches from products; observers reindex).

All of these write audit rows (`category.created|updated|moved|deleted`, `tag.created|updated|deleted`).

## UI

`Pages/Admin/Products/{Index,Create,Edit,Form}.tsx`, `Pages/Admin/Categories/Index.tsx`, `Pages/Admin/Tags/Index.tsx`. Forms use React Hook Form + Zod and surface server validation errors per field. Row actions use a confirmation dialog (with a required reason for reject/suspend), results arrive as toasts via the one-shot `flash.toast` prop.

## Submission moderation

`/admin/submissions` (moderators, admins, super admins) lists submitted listings oldest first with flags (low
confidence fields, unmapped category, possible duplicate). The detail page shows the listing, sources, assets and
history. Approve publishes the listing and notifies the submitter once; Reject needs a preset reason (duplicate,
low quality, not a product, spam, unsafe, other; `other` needs a note) plus an optional note of up to 500 characters.
Repeating a decision is a no-op. Nobody can approve or reject a listing they submitted themselves, super admins included.
