# Search engine submissions

Tells Bing and Google when a blog post, product or forum thread is published, changed or removed. Settings, keys, "Submit now" and the log: **Admin -> Search engines** (Super Admin only). Neither engine guarantees that it will visit or list a page.

## What each engine supports

| Engine | How | Notes |
|---|---|---|
| Bing | [IndexNow](https://www.bing.com/indexnow/getstarted): page addresses in batches, confirmed by a key file on the site | No account needed. Other participating engines get the addresses too. |
| Google | [`sitemaps.submit`](https://developers.google.com/webmaster-tools/v1/sitemaps/submit) in the Search Console API, plus honest `<lastmod>` dates in the sitemap | Google does not take part in IndexNow. Its [sitemap ping was retired](https://developers.google.com/search/blog/2023/06/sitemaps-lastmod-ping), and its [Indexing API](https://developers.google.com/search/apis/indexing-api/v3/quickstart) is only for job postings and livestreams, so neither is used. |

## How it works

1. `AnnounceContent` observes `BlogPost`, `Product` and `ForumPost` and compares the public state before and after each save, so every publishing path is covered. `PublicPage` decides what is public (no drafts, pending, hidden, noindex or thin pages) and which attributes count as a real change. Code that bypasses model events (`saveQuietly`, query-builder updates) is not seen.
2. After the commit, `SubmissionQueue` writes a row to `search_submissions`: at most one waiting row per page and engine. The same page goes to Bing at most every 10 minutes, the sitemap to Google at most once an hour.
3. Every minute the scheduler (`indexing:send`) queues `SendSearchSubmissions` when something is due. It checks again that each page is still public, then sends. "Submit now" queues the same job at once.
4. Temporary failures (no answer, 429, 5xx) are retried after 1, 5, 30, 120 and 360 minutes, or later if the engine asks for it. Refusals (wrong key, no access) fail at once with an explanation.

`content_updated_at` on the three tables records when the text itself changed; the sitemap uses it for `<lastmod>`. `updated_at` is not used because votes move it.

Rows are kept for 90 days. Limits are in `config/indexing.php`.

## Setup on the live site

1. `php artisan migrate --force` (two migrations), then restart the queue worker (`php artisan horizon:terminate`). The scheduler must be running.
2. `APP_URL` must be the real public address. Real calls are made only with `APP_ENV=production`, or with `SEARCH_ENGINES_EXTERNAL=true`.
3. **Bing:** switch on "Send page addresses to Bing" and save. Open the key file from the page: it must show one line of letters and numbers. If it does not, a web server rule for static `.txt` files or a firewall is in the way.
4. **Google:** verify the site in Search Console. In Google Cloud, enable the Google Search Console API, create a service account and a JSON key. In Search Console add the service account's email as a user with **Full** permission. Paste the JSON and the property name on the page.
5. Switch on "Submit new pages automatically", save, press "Submit now" and look at the list.
