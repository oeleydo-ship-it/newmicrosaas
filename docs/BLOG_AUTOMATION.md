# Blog automation

Plans, writes, checks and publishes blog articles on the server. A super admin turns it on once under **Admin → Blog → Settings**. After that only two processes matter: the Laravel scheduler and Horizon. No page has to be open and nobody has to be signed in.

## Turning it on

1. Run `php artisan migrate --force`.
2. Make sure the scheduler and Horizon run all the time (see "Production processes").
3. Open Admin → Blog → Settings as a super admin. Choose the provider, enter its API key, set the schedule and a monthly budget, tick "Write and publish articles automatically", save.
4. Open Admin → Blog → Automation. The "Server" card must report no problems; `php artisan blog:health` shows the same on the command line.

For a first test, use **Generate with AI** with "Manual approval". It writes one article now and leaves it in the review queue.

## How it works

`blog:tick` runs every minute and only reads the database. It fills the calendar, starts entries that are due, queues articles whose publication time has come, resumes interrupted runs, makes up for missed ones and checks the workers. Everything slow happens in queued jobs:

| Step | Job | Queue |
|---|---|---|
| Read the news daily; find lasting topics when the backlog runs low | `DiscoverBlogTopicsJob` | `blog-generation` |
| Outline and article | `GenerateBlogArticleJob` | `blog-generation` |
| Title, description, slug, tags, internal links, FAQ | `OptimizeBlogSEOJob` | `blog-seo` |
| Featured image (optional) | `GenerateFeaturedImageJob` | `blog-images` |
| Quality checks | `ValidateBlogContentJob` | `blog-seo` |
| Publish now, set a date, or hold for review | `ScheduleBlogPublicationJob` | `blog-publishing` |
| Publish when the time has come | `PublishBlogArticleJob` | `blog-publishing` |
| Sitemap | `RefreshBlogSitemapJob` | `blog-maintenance` |
| Rewrite one section on request | `RegenerateBlogSectionJob` | `blog-generation` |
| Write and post a forum thread | `WriteForumThreadJob` | `blog-generation` |

Each finished step is stored, so a retry or a restart continues with the next step and does not pay for finished ones again.

**Example.** Two articles a day, writing at 02:00, publishing at 09:00 and 17:00, `Asia/Dubai`, 1,500 to 2,000 words, "Scheduled automatic". At 02:00 Dubai time two articles are started, one after the other. Each is published at its own time if it passes the checks.

### Modes

- **Manual approval:** every article waits in the review queue.
- **Fully automatic:** published as soon as it passes the checks.
- **Scheduled automatic:** published at the set times if it passes the checks.

An article that fails a check is never published by itself in any mode. It goes to the review queue with the reason.

### Trending topics

When "Write about what is trending in technology and AI" is on (the default), the automation reads the public feeds in `config/blog.php` (`trends.feeds`: TechCrunch, The Verge, Ars Technica, MIT Technology Review, WIRED, OpenAI, Google AI, Hugging Face, Hacker News) at least every 20 hours, and again before an automatic article when the last look is more than 6 hours old. The AI groups the reports of the last four days and proposes subjects. "What to follow" in the settings steers the choice; artificial intelligence comes first by default.

- A topic counts only if it rests on reports that were really read. Its strength is the number of outlets plus Hacker News points; it is not search volume.
- Trending topics go ahead of lasting ones and expire after 5 days. The Topics page shows their sources.
- The article gets the headlines and summaries of the feeds, not the full reports. It must link at least one of them and use its own words, otherwise it goes to the review queue.
- A feed that cannot be read is skipped and noted in History. If none can be read, normal topic search goes on.
- Each search is one more AI call and counts towards the budget.

News articles carry a higher risk of mistakes than lasting subjects. "Manual approval" is the safer mode for them.

Feeds are read through `SafeFetcher`. Publishers can change their feeds or terms, so check the list now and then.
### Safety

- **Duplicates:** calendar entries, active runs and slugs are unique in the database. Rows are locked when a job starts, so a job delivered twice does its work once.
- **Budget:** the highest possible cost of a call is reserved before the call. If it does not fit, the call is not made and super admins are notified. A call whose result is unclear, such as a timeout, stays counted. Models without a known price cannot be used with a budget until prices are entered.
- **Retries:** temporary failures are retried with growing pauses, and the provider's `Retry-After` is respected. A refused key or an exhausted account fails at once.
- **Downtime:** missed articles are made up for within the limits in the settings. Several overdue articles are published with a gap (`BLOG_PUBLISH_GAP_MINUTES`), not all at once.
- **Pausing** stops new articles. Articles that already have a publication date are still published.
- **Content:** the AI's HTML is cleaned, and external links and links to pages that do not exist are removed. The checks look for unsupported figures, quotes and studies. They reduce the risk of false statements but cannot rule it out, so read a sample regularly.
- **Topics:** search volume and difficulty are only shown when someone entered them. They are never estimated.

### Alerts

Super admins get an in-app and email notification after 3 failures in a row, when the budget is used up, and when the workers or a queue have stopped for 15 minutes. If the scheduler itself stops, nothing inside the app can report that. Monitor it from outside: `php artisan blog:health` exits with an error code when something is wrong.

## Automatic forum threads

Admin → Forum → **Automatic threads** (super admin only). The same heartbeat, AI provider, key and monthly budget as the blog; it works whether or not the blog automation is on.

- **Whose name.** Threads belong to the super admin who switches this on, and "Post one now" uses the account that presses the button. They are never posted as other members, and there are no automatic replies or votes from others. If that account stops being a super admin, posting stops.
- **Label.** `forum_posts.is_automated` shows readers "AI-assisted" in the feed and on the thread.
- **When.** 1 to 6 a day, spread evenly over the posting hours. A time missed by more than two hours is skipped.
- **What.** News threads (from the feeds in `config('blog.trends.feeds')`, linked to the report) and lasting questions take turns. By default every category except product launches and show-and-tell.
- **Checks before posting.** Length, category, no links or placeholders, no first-person stories, no topic to avoid (blog settings), no word from the forum spam filter, not close to an existing thread, no copied sentences. A rejected answer is written again, at most three times; then that time is skipped and the reason is shown on the page.

Settings are in `forum_automation_settings`; attempts are `blog_generation_runs` of kind `forum`, listed in the blog history.

## Production processes

**Scheduler** (crontab of the site user):

```
* * * * * cd /path/to/site && php artisan schedule:run >> /dev/null 2>&1
```

**Horizon** under Supervisor (`/etc/supervisor/conf.d/horizon.conf`):

```ini
[program:horizon]
command=php /path/to/site/artisan horizon
directory=/path/to/site
user=www-data
autostart=true
autorestart=true
redirect_stderr=true
stdout_logfile=/var/log/horizon.log
stopwaitsecs=660
```

`stopwaitsecs` is longer than the longest blog job (600 s), so a restart does not cut an article off. If it happens anyway, the run is resumed. With systemd, use `Restart=always` and `TimeoutStopSec=660`.

On every deploy: `php artisan migrate --force`, `php artisan config:cache`, then `php artisan horizon:terminate`. The process manager starts Horizon again with the new code.

**Timeouts.** They have to stay in this order: AI call (180 s) < job (at most 600 s) < supervisor (630 s) < `retry_after` of the `redis-blog` connection (780 s). The blog has its own connection because the default one hands a job out again after 240 s.

**Redis** must not evict queue data: `maxmemory-policy noeviction`, with persistence on.

**Workers.** By default one article is written at a time. For more, raise "Articles written at the same time" in the settings and `BLOG_GENERATION_WORKERS` to the same number. Allow about 200 MB of memory per worker.

Hosting without permanent processes (most shared hosting) cannot run Horizon.

## Configuration

Everything an editor needs is on the settings page. API keys entered there are stored encrypted, are never sent back to the browser, and take precedence over `ANTHROPIC_API_KEY`, `GEMINI_API_KEY` and `OPENAI_API_KEY` in `.env`. The OpenAI key is the same one the rest of the site uses. Technical values and model prices are in `config/blog.php`; the environment variables are listed in `docs/ENV.md`.

Providers change prices. Compare the prices in `config/blog.php` with the provider's price list now and then, because the budget is calculated from them.

## Commands

| Command | Purpose |
|---|---|
| `php artisan blog:tick` | One round of the engine (scheduled every minute) |
| `php artisan blog:health` | State of scheduler and workers; error code if something is wrong |
| `php artisan blog:prune` | Deletes old log entries (scheduled daily at 04:40) |

## Problems

| What you see | What to do |
|---|---|
| "The scheduler has not run" | Check the cron entry |
| Entries stay on "Queued" | Horizon is not running, or was not restarted after a deploy |
| "refused the API key" | Enter a valid key in the settings, then press Retry in History |
| Articles keep landing in the review queue | Open one: the failed check gives the reason. Often the word range is too narrow for the model |
| Nothing is written although it is on | Check budget, daily and monthly limits on the Automation page |

## Tables

`blog_posts`, `blog_categories`, `blog_tags`, `blog_post_tags`, `blog_topics`, `blog_automation_settings`, `blog_generation_schedules` (the calendar), `blog_generation_runs` (attempts and their state), `blog_generation_logs`, `blog_ai_usage` (tokens and cost of each call), `blog_post_daily_views`.
