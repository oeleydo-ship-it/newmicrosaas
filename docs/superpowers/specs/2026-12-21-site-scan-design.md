# Site Scan, deeper SEO checks and server-rendered pages

Status: approved in conversation on 2026-12-21 (report access changed from "anyone with the link" to "signed-in owner only").

## Why
A scan of newmicrosaas.com scored 79. Both failures and two of the four warnings come from an empty server response that
JavaScript fills in. The free checker should also bring makers in, so it should find more and cover whole sites.

## Goals
- Our own pages arrive with their heading, text and links in the HTML; home title no longer doubles the site name.
- About 12 more on-page checks; pages built with JavaScript are analysed after rendering when the browser is available.
- `/tools/site-scan`: background scan of up to 25 pages, saved report, one sub-page per scanned URL.
- Only the signed-in person who ran a scan can open it. Everyone else, admins included, gets a 404.

## Non-goals
Scheduled site scans, PDF export, sharing links, keyword/backlink data, scanning past 25 pages.

## Approaches
1. Reports open to anyone with the link: easy to share, but lets people circulate reports about sites they don't own.
2. **Signed-in owner only (picked by the user).** More private; needs an account.
3. Public, indexable reports: many thin pages about other sites' problems.

Crawl execution: one long job would exceed the 200 s worker limit. Pages are stored as rows and a short job works through
them, then queues itself again, so a scan survives a worker restart.

## Rules
- Every request goes through SafeFetcher; rendering goes through the isolated screenshot browser with the same guard.
- Same host only (www and non-www count as one). robots.txt Disallow/Allow for `*` and our bot name is respected.
- Limits (config/site_scan.php): 25 pages, 5 scans per user per day, one running scan per user, kept 90 days.
- Reports are noindex and never in the sitemap; the tool's landing page is indexed and in the sitemap.
- If the browser is unavailable the report is still produced, with today's "read without JavaScript" note.
- Email must be verified to start a scan, like other signed-in write actions.

## Builder's calls
Limits above; site score = average page score minus points for site-wide problems; polling for progress.
