<?php

namespace App\Domain\Content\Jobs;

use App\Domain\Discovery\Jobs\SitemapGenerator;
use Illuminate\Contracts\Queue\ShouldBeUniqueUntilProcessing;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** Rebuilds the sitemap after a publication, so that it is fresh before the first crawler asks. */
class RefreshBlogSitemapJob implements ShouldBeUniqueUntilProcessing, ShouldQueue
{
    use Queueable;

    public int $tries;

    public int $timeout;

    public int $uniqueFor = 600;

    public function __construct()
    {
        $config = config('blog.jobs.sitemap');
        $this->tries = $config['tries'];
        $this->timeout = $config['timeout'];
        $this->onConnection(config('blog.queue.connection'))->onQueue($config['queue']);
    }

    /** @return list<int> */
    public function backoff(): array
    {
        return config('blog.jobs.sitemap.backoff');
    }

    /** @return list<string> */
    public function tags(): array
    {
        return ['blog', 'sitemap'];
    }

    public function handle(): void
    {
        if (SitemapGenerator::needsRegeneration()) {
            (new SitemapGenerator)->handle();
        }
    }
}
