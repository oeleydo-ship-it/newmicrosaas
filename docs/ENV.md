# Environment variables

> **Local development only.** These defaults (database password, MinIO keys, Meilisearch master key, passwordless Redis) are dev credentials for `docker-compose.yml`, which binds all ports to 127.0.0.1. Never reuse them in production; set strong secrets and use managed/hardened services there.

Every variable in `.env.example`. Copy it to `.env` and run `php artisan key:generate` (inside the `app` container). Defaults point at the docker compose services.

Note: docker compose does not inject `.env` into the PHP containers; Laravel reads it from the bind-mounted project root. Compose itself reads `.env` for `${...}` substitution (ports, DB/MinIO/Meilisearch credentials).

| Variable | Default | Purpose |
|---|---|---|
| `APP_NAME` | `"AI SaaS Directory"` | Application display name (also used for mail from-name and VITE_APP_NAME). |
| `APP_ENV` | `local` | Runtime environment (`local`, `testing`, `production`). |
| `APP_KEY` | `` | Encryption key. Generate with `php artisan key:generate`; never commit. |
| `APP_DEBUG` | `true` | Show detailed errors. Must be `false` in production. |
| `APP_URL` | `http://localhost:8000` | Public base URL of the app. |
| `APP_LOCALE` | `en` | Default locale. |
| `APP_FALLBACK_LOCALE` | `en` | Fallback locale. |
| `APP_FAKER_LOCALE` | `en_US` | Locale used by Faker factories/seeders. |
| `APP_MAINTENANCE_DRIVER` | `file` | Maintenance mode driver (`file` or `cache`). |
| `BCRYPT_ROUNDS` | `12` | Bcrypt cost factor for password hashing. |
| `LOG_CHANNEL` | `stack` | Default log channel. |
| `LOG_STACK` | `single` | Channels in the `stack` channel. |
| `LOG_DEPRECATIONS_CHANNEL` | `null` | Channel for deprecation warnings (`null` disables). |
| `LOG_LEVEL` | `debug` | Minimum log level. |
| `DB_CONNECTION` | `pgsql` | Database driver. PostgreSQL (`pgsql`) is the source of truth. |
| `DB_HOST` | `postgres` | Postgres host (docker service `postgres`). |
| `DB_PORT` | `5432` | Postgres port inside the network. |
| `DB_DATABASE` | `aidirectory` | Database name. Tests use `<DB_DATABASE>_test` (created by `docker/postgres/init`). |
| `DB_USERNAME` | `aidirectory` | Postgres user (also seeds the postgres container). |
| `DB_PASSWORD` | `secret` | Postgres password (also seeds the postgres container). Change outside dev. |
| `SESSION_DRIVER` | `redis` | Session store (`redis`). |
| `SESSION_LIFETIME` | `120` | Session lifetime in minutes. |
| `SESSION_ENCRYPT` | `false` | Encrypt session payloads. |
| `SESSION_PATH` | `/` | Session cookie path. |
| `SESSION_DOMAIN` | `null` | Session cookie domain (`null` = current host). |
| `BROADCAST_CONNECTION` | `log` | Broadcast driver (`log` until realtime is added). |
| `FILESYSTEM_DISK` | `s3` | Default filesystem disk (`s3` = MinIO locally). |
| `QUEUE_CONNECTION` | `redis` | Queue backend (`redis`, processed by Horizon). |
| `QUEUE_RETRY_AFTER` | `240` | Seconds a reserved job stays invisible before another worker may take it (applies to the redis, database and beanstalkd connections). MUST be greater than the longest job `$timeout` (`RunExtraction`: 180s) or a slow job is run twice; `QueueRetryAfterTest` enforces it. Horizon's supervisor `timeout` (200s) sits between the two. |
| `CACHE_STORE` | `redis` | Cache store (`redis`). |
| `CACHE_PREFIX` | `aidirectory` | Prefix for cache keys. |
| `REDIS_CLIENT` | `phpredis` | PHP Redis client (`phpredis`). |
| `REDIS_HOST` | `redis` | Redis host (docker service `redis`). |
| `REDIS_PASSWORD` | `null` | Redis password (`null` = none). |
| `REDIS_PORT` | `6379` | Redis port. |
| `MAIL_MAILER` | `smtp` | Mail transport (`smtp` to Mailpit locally). |
| `MAIL_SCHEME` | `null` | SMTP scheme (`null` = plain). |
| `MAIL_HOST` | `mailpit` | SMTP host (docker service `mailpit`). |
| `MAIL_PORT` | `1025` | SMTP port. |
| `MAIL_USERNAME` | `null` | SMTP username. |
| `MAIL_PASSWORD` | `null` | SMTP password. |
| `MAIL_FROM_ADDRESS` | `"hello@example.com"` | Default from address. |
| `MAIL_FROM_NAME` | `"${APP_NAME}"` | Default from name. |
| `AWS_ACCESS_KEY_ID` | `minioadmin` | S3/MinIO access key (also the MinIO root user locally). |
| `AWS_SECRET_ACCESS_KEY` | `minioadmin` | S3/MinIO secret key (also the MinIO root password locally). |
| `AWS_DEFAULT_REGION` | `us-east-1` | S3 region. |
| `AWS_BUCKET` | `aidirectory` | Bucket name (auto-created in MinIO). |
| `AWS_ENDPOINT` | `http://minio:9000` | S3 endpoint used by the app (docker service `minio`). |
| `AWS_URL` | `http://localhost:9000/aidirectory` | Public URL prefix for stored objects. |
| `AWS_USE_PATH_STYLE_ENDPOINT` | `true` | Path-style addressing; required for MinIO. |
| `SCOUT_DRIVER` | `meilisearch` | Laravel Scout search driver (`meilisearch`). |
| `SCOUT_QUEUE` | `true` | Index updates run on the queue (Horizon). Tests force `false` and the `collection` driver. |
| `MEILISEARCH_HOST` | `http://meilisearch:7700` | Meilisearch URL (docker service `meilisearch`). |
| `MEILISEARCH_KEY` | `dev-master-key-change-me` | Meilisearch master key (also seeds the container). Change outside dev. |
| `SCREENSHOT_SERVICE_URL` | `http://screenshot:3000` | Internal URL of the screenshot service (placeholder until Task 9). |
| `VITE_APP_NAME` | `"${APP_NAME}"` | App name exposed to the frontend bundle. |
| `FORWARD_APP_PORT` | `8000` | Host port for the app (container 8000). |
| `FORWARD_VITE_PORT` | `5173` | Host port for the Vite dev server. |
| `FORWARD_DB_PORT` | `5432` | Host port for Postgres. |
| `FORWARD_REDIS_PORT` | `6379` | Host port for Redis. |
| `FORWARD_MEILISEARCH_PORT` | `7700` | Host port for Meilisearch. |
| `FORWARD_MINIO_PORT` | `9000` | Host port for the MinIO S3 API. |
| `FORWARD_MINIO_CONSOLE_PORT` | `9001` | Host port for the MinIO console. |
| `FORWARD_MAILPIT_PORT` | `1025` | Host port for Mailpit SMTP. |
| `FORWARD_MAILPIT_DASHBOARD_PORT` | `8025` | Host port for the Mailpit web UI. |

## Test database

`aidirectory_test` (used by `php artisan test`) is created by `docker/postgres/init/01-test-db.sh` only when the `pgdata` volume is fresh. On an existing volume create it with:

```
docker compose exec postgres psql -U aidirectory -d aidirectory -c "CREATE DATABASE aidirectory_test OWNER aidirectory;"
```

## Trusted proxies

| Variable | Default | Purpose |
|---|---|---|
| `TRUSTED_PROXIES` | _(empty)_ | Proxies whose `X-Forwarded-For/Host/Port/Proto/Prefix` headers are trusted. Empty = none trusted: forwarding headers are ignored and the client IP is the TCP peer. `*` or a comma-separated list of IPs/CIDRs (e.g. `10.0.0.0/8,172.16.0.0/12`). |

Rate limiters (`submit`, `analyze-guest`, search) key on `$request->ip()`. If you run behind a load balancer and leave this empty, every visitor shares the proxy's IP; if you set it too broadly, clients can spoof `X-Forwarded-For` and evade limits. **`*` is only safe when the proxy strips client-supplied forwarding headers** (and the app is not reachable except through it). Prefer listing your proxy CIDRs.

## Running tests

Tests use the `aidirectory_test` database. Copy `.env.testing.example` to `.env.testing` (git-ignored) and fill in `APP_KEY`/`DB_PASSWORD` from `.env`; Laravel loads it whenever `APP_ENV=testing`, so `php artisan test` and `php artisan migrate:fresh --env=testing` never touch the dev database. As a second line of defence `migrate:fresh`, `migrate:refresh`, `migrate:reset`, `migrate:rollback` and `db:wipe` refuse to run unless the connected database name ends in `_test`, `APP_ENV=testing`, or `ALLOW_DESTRUCTIVE_DB=1` is set deliberately.

Real-Redis tests (the extraction concurrency semaphore) are excluded from the default run: `php artisan test --group=redis`.

## Submission / extraction

| Variable | Default | Purpose |
|---|---|---|
| `SUBMISSION_MAX_CONCURRENT_EXTRACTIONS` | `5` | Global cap on simultaneous extractions. |
| `SUBMISSION_CONCURRENCY_STORE` | `redis` | Store for the lease semaphore (`redis` uses atomic Lua scripts). |
| `SUBMISSION_REDIS_CONNECTION` / `SUBMISSION_REDIS_PREFIX` | `default` / `extraction` | Redis connection and key prefix of the lease set. |
| `SUBMISSION_SLOT_TTL` | `300` | Seconds before an unreleased lease expires. |
| `SUBMISSION_MAX_ACTIVE_PER_USER` / `SUBMISSION_MAX_PER_DAY` | `3` / `25` | Per-user caps. |

## AI enrichment (config/ai.php)

| Variable | Default | Purpose |
|---|---|---|
| `AI_DRIVER` | `fake` in local/testing, unset otherwise | `openai` or `fake`. Outside local/testing a missing or unknown driver makes extraction fail with `ai_not_configured`. |
| `OPENAI_API_KEY` | empty | Secret. Server-side only; never logged, never sent to the frontend. Missing key = `ai_not_configured`. |
| `AI_MODEL` | `gpt-4o-mini` | Model name; must have a price entry in `config/ai.php` for cost accounting. |
| `AI_TEMPERATURE` | `0.2` | Sampling temperature. |
| `AI_MAX_OUTPUT_TOKENS` | `1200` | Output cap per call. |
| `AI_TIMEOUT` | `30` | HTTP timeout (seconds) for the OpenAI call. |
| `AI_MAX_TOKENS_PER_SUBMISSION` | `20000` | Ceiling of tokens (in+out) per submission across attempts; also bounds prompt size. |

See `docs/EXTRACTION.md`.
| `SCREENSHOT_SERVICE_URL` | `http://screenshot-service:3000` | Fixed, operator-set base URL of the internal screenshot service (compose network `screenshot_api`). Never user-controlled. Empty = screenshots off. |
| `SCREENSHOT_SERVICE_TOKEN` | empty | Secret, 16+ chars. Sent as `X-Screenshot-Token` and compared in constant time by the service, which refuses to start without it. Docker compose passes the same value to the `screenshot-service` container. Blank in `.env.example`; with no token the app captures no screenshots. |
| `SCREENSHOT_DRIVER` | `http` if the URL and token are set, else `null`; `null` under `APP_ENV=testing` | `http` or `null`. |
| `SCREENSHOT_TIMEOUT` | `30` | Seconds the app waits for the service (the service enforces its own 22s request budget (plus 3s queue wait and 3s DNS pre-check)). |
| `SCREENSHOT_ASSETS_BUDGET` | `20` | Shared seconds for fetching logo/og-image/favicon candidates (3 max, each also capped at 10s). |
| `SCREENSHOT_MAX_CONCURRENCY` | `2` | Compose only: pages the service renders at once; extra requests wait up to 3s, then get `busy`. |
| `SCREENSHOT_DISK` | `s3` | Filesystem disk for processed images; must be private. Objects: `submissions/{id}/{kind}-{sha256-prefix}.webp`. |

Service-internal tunables (container env, rarely changed): `NAVIGATION_TIMEOUT_MS` (15000), `REQUEST_BUDGET_MS` (22000), `MAX_RESOURCE_BYTES` (10MB), `MAX_TOTAL_BYTES` (25MB), `MAX_SCREENSHOT_BYTES` (8MB), `CHROMIUM_SANDBOX` (`true`), `EGRESS_PROXY_URL` (set by compose). See docs/SCREENSHOTS.md.

## Blog automation (config/blog.php)

All optional. Keys and schedule are normally set under Admin → Blog → Settings. See `docs/BLOG_AUTOMATION.md`.

| Variable | Default | Purpose |
|---|---|---|
| `ANTHROPIC_API_KEY` / `GEMINI_API_KEY` | empty | Secret. Used when no key is saved in the settings. OpenAI uses `OPENAI_API_KEY`. |
| `BLOG_QUEUE_CONNECTION` | `redis-blog` with Redis queues, else `QUEUE_CONNECTION` | Queue connection of the blog jobs. |
| `BLOG_QUEUE_RETRY_AFTER` | `780` | Seconds before Redis hands a job out again; must exceed the Horizon timeout of 630 s. |
| `BLOG_GENERATION_WORKERS` / `BLOG_CONTENT_WORKERS` | `1` / `1` | Horizon workers for writing, and for SEO, images and checks. |
| `BLOG_DISCOVER_TRIES`, `BLOG_GENERATE_TRIES`, `BLOG_SEO_TRIES`, `BLOG_VALIDATE_TRIES`, `BLOG_IMAGE_TRIES` | `4`, `5`, `5`, `5`, `3` | Attempts per job. |
| `BLOG_AI_TIMEOUT` | `180` | Seconds for one AI call. |
| `BLOG_AI_MAX_OUTPUT_TOKENS` | `16000` | Output cap per call; also used to reserve budget. |
| `BLOG_OPENAI_RPM` / `BLOG_ANTHROPIC_RPM` / `BLOG_GEMINI_RPM` | `20` / `20` / `10` | Calls per minute to each provider. |
| `BLOG_PUBLISH_GAP_MINUTES` | `60` | Gap between overdue articles after downtime. |

## Search engine submissions (config/indexing.php)

Optional. Switches and keys are set under Admin → Search engines. See `docs/SEARCH_ENGINES.md`.

| Variable | Default | Purpose |
|---|---|---|
| `SEARCH_ENGINES_EXTERNAL` | `true` with `APP_ENV=production`, else `false` | Allow real calls to Bing and Google. |
| `INDEXNOW_ENDPOINT` | `https://api.indexnow.org/indexnow` | Where page addresses are sent. |
