# Architecture Overview

## Stack
- **Monolith:** Laravel (PHP 8.3+) + Inertia.js + React + TypeScript (with SSR bundle `bootstrap/ssr/ssr.js`).
- **Storage:** PostgreSQL 16 (source of truth), Redis 7 (cache, Horizon queues, rate limiters), Meilisearch (Scout search index), S3-compatible object storage (MinIO locally).
- **Isolated Screenshot Service:** `screenshot-service/` running Playwright on an isolated Docker network behind CoreDNS + Squid egress proxy.

## Domain Structure (`app/Domain/*`)
- **Identity:** Roles (`super_admin`, `admin`, `moderator`, `product_owner`, `user`), permissions, public/private profiles (`/u/{username}`), account deletion anonymization.
- **Catalog:** Products, categories, tags, features, images, links, table-driven 301 redirects, product merging (`ProductMergeRegistry`), homepage feed cache (`HomeFeed`).
- **Submission & Extraction:** URL normalization, duplicate detection, SSRF-guarded `SafeFetcher`, queued `RunExtraction` pipeline (metadata, Playwright screenshots, JSON-schema-validated AI enrichment), editable preview, moderator approval.
- **Community:** Idempotent product upvotes (`ON CONFLICT`), burst abuse flagging (`abuse_flags`), Bayesian-rated reviews (`RatingCalculator`), helpful votes, reports, revisions, owner responses, private bookmarks, deduplicated queued notifications (`Notifier`).
- **Launch:** Scheduled product launches (`launches`, `launch_votes`, `launch_comments`, `launch_rankings`), DST-safe launch timezone bounds, idempotent minute-level activation, immutable daily ranking snapshots, embeddable SVG award badges (`/badges/{launch}.svg`).
- **Discovery:** Time-decayed trending scorer (`RecomputeTrending` every 10 min), deterministic + curated alternatives (`AlternativesFinder`), canonical side-by-side comparisons (`/compare/{a}-vs-{b}`), ordered public/private collections, feature-flagged AI natural-language search (`POST /search/ai`) with keyword fallback, chunked XML sitemaps (`SitemapGenerator`).
- **Owner & Analytics:** Domain ownership claiming (DNS TXT, `SafeFetcher` well-known file, domain email), owner portal with moderated significant edits (`name`, `website_url`), privacy-preserving queued analytics (`VisitorHasher`, `TrackEvent`, idempotent `AggregateAnalytics`, `PruneAnalytics`), open-redirect-free outbound tracker (`/go/{slug}`).
- **Billing:** Feature-flagged (`monetization.enabled`, off by default) Stripe webhook receiver (`StripeSignatureVerifier`, idempotent `stripe_events`), integer minor-unit ledger (`payments`, `subscriptions`, `sponsored_placements`), separate non-organic `SponsoredSlot`.
- **Admin:** Role-matrix-enforced dashboard, masked secret settings, maintenance mode (admins bypass), safe retry for failed extractions only, `audit_logs`, `moderation_actions`, `ai_usage_logs`, admin-gated Horizon.

## Security Boundaries
- Single outbound HTTP egress point: `App\Support\Security\SafeFetcher` (DNS pinning, private-IP blocking, redirect re-validation, byte/timeout caps).
- Server-side authorization via Policies + `role` middleware + `Gate::before`.
- Security headers (`SecurityHeaders` middleware: CSP, `nosniff`, `DENY`, `Referrer-Policy`, HSTS).
