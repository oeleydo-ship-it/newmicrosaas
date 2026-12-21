<?php

$usd = static fn (float $dollars): int => (int) round($dollars * 1_000_000); // price per 1M tokens (or per image) in micro-dollars

/*
| AI Blog Automation (docs/BLOG_AUTOMATION.md). What an admin changes day to day lives in the
| blog_automation_settings table; this file holds the engineering limits.
*/
return [
    'queue' => [
        // A connection of its own: AI jobs run longer than the default connection's retry_after (240 s) allows.
        'connection' => env('BLOG_QUEUE_CONNECTION') ?: (env('QUEUE_CONNECTION', 'database') === 'redis' ? 'redis-blog' : env('QUEUE_CONNECTION', 'database')),
    ],

    /*
    | Per job: queue, attempts that may end in an exception (tries), seconds (timeout), waits between attempts (backoff).
    | Keep every timeout at or below its Horizon supervisor timeout, and that below BLOG_QUEUE_RETRY_AFTER (config/queue.php).
    */
    'jobs' => [
        'discover' => ['queue' => 'blog-generation', 'tries' => (int) env('BLOG_DISCOVER_TRIES', 4), 'timeout' => 300, 'backoff' => [60, 300, 900]],
        'forum' => ['queue' => 'blog-generation', 'tries' => 3, 'timeout' => 360, 'backoff' => [60, 300]],
        'generate' => ['queue' => 'blog-generation', 'tries' => (int) env('BLOG_GENERATE_TRIES', 5), 'timeout' => 600, 'backoff' => [60, 240, 900, 3600]],
        'section' => ['queue' => 'blog-generation', 'tries' => 3, 'timeout' => 300, 'backoff' => [60, 300]],
        'seo' => ['queue' => 'blog-seo', 'tries' => (int) env('BLOG_SEO_TRIES', 5), 'timeout' => 420, 'backoff' => [60, 240, 900, 3600]],
        'validate' => ['queue' => 'blog-seo', 'tries' => (int) env('BLOG_VALIDATE_TRIES', 5), 'timeout' => 600, 'backoff' => [60, 240, 900, 3600]],
        'image' => ['queue' => 'blog-images', 'tries' => (int) env('BLOG_IMAGE_TRIES', 3), 'timeout' => 420, 'backoff' => [60, 300]],
        'schedule' => ['queue' => 'blog-publishing', 'tries' => 5, 'timeout' => 60, 'backoff' => [15, 60, 240]],
        'publish' => ['queue' => 'blog-publishing', 'tries' => 5, 'timeout' => 60, 'backoff' => [15, 60, 240]],
        'sitemap' => ['queue' => 'blog-maintenance', 'tries' => 3, 'timeout' => 180, 'backoff' => [60, 300]],
    ],

    'engine' => [
        'plan_days' => 14,               // how far ahead the calendar is filled
        'grace_minutes' => 10,           // later than this counts as a missed run (the server was down)
        'stale_minutes' => 25,           // an active run without a heartbeat for this long lost its worker
        'max_recoveries' => 3,           // times one run may be put back on the queue after losing its worker
        'max_runs_per_article' => 3,     // automatic runs per slot, each with its own job retries
        'retry_failed_after_minutes' => 60,
        'retry_failed_within_hours' => 48,
        'publish_gap_minutes' => (int) env('BLOG_PUBLISH_GAP_MINUTES', 60), // spacing of late publications
        'min_backlog' => 10,
        'discover_batch' => 12,
        'discovery_cooldown_hours' => 6,
        'failure_alert_threshold' => 3,
        'worker_alert_minutes' => 15,
        'log_keep_days' => 90,
    ],

    /*
    | Trending topics. Feeds the publishers offer to the public, read about once a day; only their headlines and summaries
    | are used. An article built on them links its sources. Changing the list needs no other change.
    */
    'trends' => [
        'feeds' => [
            'TechCrunch AI' => 'https://techcrunch.com/category/artificial-intelligence/feed/',
            'TechCrunch' => 'https://techcrunch.com/feed/',
            'The Verge' => 'https://www.theverge.com/rss/index.xml',
            'Ars Technica' => 'https://feeds.arstechnica.com/arstechnica/technology-lab',
            'MIT Technology Review' => 'https://www.technologyreview.com/feed/',
            'WIRED AI' => 'https://www.wired.com/feed/tag/ai/latest/rss',
            'OpenAI' => 'https://openai.com/news/rss.xml',
            'Google AI' => 'https://blog.google/technology/ai/rss/',
            'Hugging Face' => 'https://huggingface.co/blog/feed.xml',
            'Hacker News' => 'https://hn.algolia.com/api/v1/search?tags=front_page&hitsPerPage=40',
        ],
        'focus' => 'Artificial intelligence first (new models, AI tools and agents, what they mean for work), then software, SaaS, developer tools, security and other technology',
        'timeout' => 6,               // seconds per feed
        'refresh_hours' => 20,        // look for trends at least this often
        'before_writing_hours' => 6,  // and again before an automatic article when the last look is older than this
        'max_age_hours' => 96,        // of a report
        'per_feed' => 12,
        'max_items' => 90,
        'summary_chars' => 1200,
        'min_summary_chars' => 60,
        'max_sources' => 5,           // per topic
        'topics' => 8,                // proposals per search
        'keep_days' => 5,             // an unused trending topic expires after this
        'copy_limit' => 0.2,          // share of a summary's 5-word phrases that may reappear in the article
    ],

    'http' => [
        'timeout' => (int) env('BLOG_AI_TIMEOUT', 180),
        'connect_timeout' => 10,
        // Requests per minute we allow ourselves, per provider, across all workers.
        'requests_per_minute' => ['openai' => (int) env('BLOG_OPENAI_RPM', 20), 'anthropic' => (int) env('BLOG_ANTHROPIC_RPM', 20), 'gemini' => (int) env('BLOG_GEMINI_RPM', 10)],
        'rate_limit_wait_seconds' => 65,
        // Ceiling per call. Reasoning models count their thinking as output, so this is well above the visible text.
        'max_output_tokens' => (int) env('BLOG_AI_MAX_OUTPUT_TOKENS', 16000),
    ],

    'quality' => [
        'min_length_ratio' => 0.9,       // of the configured minimum
        'topic_similarity' => 0.6,       // 0..1; at or above = the same topic
        'content_similarity' => 0.3,     // share of 5-word phrases in common with an existing article
        'max_keyword_density' => 2.5,    // percent
        'min_flesch' => 30,              // English only
        'max_sentence_words' => 28,      // average
        'max_external_links' => 10,
        'min_internal_links' => 2,
        'max_revisions' => 1,
    ],

    /*
    | Providers. Keys come from the encrypted platform settings (Admin -> Blog -> AI settings) or the environment, and are
    | never sent to the browser. Prices are standard-tier list prices checked on 2026-12-21; for a model that is not listed
    | the admin enters its price, because a budget cannot be enforced without one.
    */
    'providers' => [
        'openai' => [
            'label' => 'OpenAI', 'setting' => 'openai_api_key', 'config' => 'ai.openai.api_key',
            // Text uses the site AI: model, key and address from Super Admin -> Settings -> AI.
            'models' => [
                'gpt-6.3-astra' => ['input' => $usd(8), 'output' => $usd(40)],
                'gpt-6.2-sol' => ['input' => $usd(2), 'output' => $usd(10)],
                'gpt-6.1-terra' => ['input' => $usd(1), 'output' => $usd(5)],
                'gpt-6-luna' => ['input' => $usd(0.10), 'output' => $usd(0.50)],
            ],
            'image_models' => [
                'gpt-image-2.6-flare' => ['input' => $usd(5), 'output' => $usd(30), 'reserve' => $usd(0.25)],
                'gpt-image-2.6-sunburst' => ['input' => $usd(5), 'output' => $usd(30), 'reserve' => $usd(0.25)],
            ],
        ],
        'anthropic' => [
            'label' => 'Anthropic', 'setting' => 'anthropic_api_key', 'config' => 'blog.keys.anthropic',
            'default_model' => 'claude-opus-5-5',
            'models' => [
                'claude-opus-5-5' => ['input' => $usd(4), 'output' => $usd(20)],
                'claude-sonnet-5-5' => ['input' => $usd(2), 'output' => $usd(10)],
                'claude-haiku-5-5' => ['input' => $usd(0.10), 'output' => $usd(0.50)],
                'claude-fable-5-2' => ['input' => $usd(8), 'output' => $usd(40)],
            ],
            'image_models' => [],
        ],
        'gemini' => [
            'label' => 'Google Gemini', 'setting' => 'gemini_api_key', 'config' => 'blog.keys.gemini',
            'default_model' => 'gemini-4-hydrogen',
            'models' => [
                'gemini-4-carbon' => ['input' => $usd(4), 'output' => $usd(20)],
                'gemini-4-neon' => ['input' => $usd(3), 'output' => $usd(15)],
                'gemini-4-hydrogen' => ['input' => $usd(1.50), 'output' => $usd(7.50)],
                'gemini-3.5-flash-lite' => ['input' => $usd(0.30), 'output' => $usd(2.50)],
            ],
            'image_models' => [
                'gemini-nano-banana-3' => ['image' => $usd(0.0336), 'reserve' => $usd(0.0336)],
                'gemini-3.1-flash-image' => ['image' => $usd(0.067), 'reserve' => $usd(0.067)],
            ],
        ],
    ],

    'keys' => [
        'anthropic' => env('ANTHROPIC_API_KEY'),
        'gemini' => env('GEMINI_API_KEY'),
    ],
];
