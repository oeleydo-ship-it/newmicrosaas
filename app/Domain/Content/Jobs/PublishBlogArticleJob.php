<?php

namespace App\Domain\Content\Jobs;

use App\Domain\Content\Automation\BlogPublisher;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** Publishes one due article. Running it twice publishes once: the publisher checks the status under a row lock. */
class PublishBlogArticleJob implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries;

    public int $timeout;

    public int $uniqueFor = 300;

    public function __construct(public int $postId)
    {
        $config = config('blog.jobs.publish');
        $this->tries = $config['tries'];
        $this->timeout = $config['timeout'];
        $this->onConnection(config('blog.queue.connection'))->onQueue($config['queue']);
    }

    public function uniqueId(): string
    {
        return (string) $this->postId;
    }

    /** @return list<int> */
    public function backoff(): array
    {
        return config('blog.jobs.publish.backoff');
    }

    /** @return list<string> */
    public function tags(): array
    {
        return ['blog', 'blog-post:'.$this->postId];
    }

    public function handle(BlogPublisher $publisher): void
    {
        $publisher->publishIfDue($this->postId);
    }

    public function failed(?\Throwable $e): void
    {
        // The post keeps its "scheduled" status and the next tick queues it again.
        \App\Domain\Content\Models\BlogGenerationLog::write('publish_failed', 'Publishing failed; it is tried again automatically.', context: ['post_id' => $this->postId, 'error' => class_basename($e ?? 'unknown')], level: 'error');
    }
}
