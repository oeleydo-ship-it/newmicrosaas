<?php

namespace App\Domain\Forum\Jobs;

use App\Domain\Content\Automation\Ai\AiException;
use App\Domain\Content\Automation\Ai\RunStopped;
use App\Domain\Content\Automation\TrendRadar;
use App\Domain\Content\Jobs\BlogPipelineJob;
use App\Domain\Content\Models\BlogGenerationLog;
use App\Domain\Content\Models\BlogGenerationRun;
use App\Domain\Forum\Actions\PublishAutomatedThread;
use App\Domain\Forum\Automation\ForumAutomation;
use App\Domain\Forum\Automation\ThreadWriter;
use App\Domain\Forum\Models\ForumAutomationSettings;
use App\Domain\Forum\Models\ForumPost;
use App\Models\User;

/** Writes one forum thread with the site AI and posts it. */
class WriteForumThreadJob extends BlogPipelineJob
{
    public const STAGE = 'forum';

    protected function work(BlogGenerationRun $run): ?string
    {
        if (isset($run->state['post_id'])) {
            return null; // posted, but the worker stopped before it could say so
        }
        $author = User::query()->find($run->state['author_id'] ?? null);
        if (! ForumAutomation::mayPost($author)) {
            throw AiException::permanent('author', 'The account that posts the threads is no longer a Super Admin.');
        }
        $settings = ForumAutomationSettings::current();
        $categories = $settings->categories();
        if ($categories->isEmpty()) {
            throw AiException::permanent('no_category', 'None of the chosen forum categories exists any more. Choose others in the settings.');
        }

        $rejected = $run->state['rejected'] ?? [];
        // News and lasting subjects take turns; after a rejected answer a lasting subject is the safer choice.
        $news = $settings->news_enabled && $rejected === [] && ForumPost::withTrashed()->where('is_automated', true)->latest('id')->value('link_url') === null;
        $reports = $news ? $this->reports() : [];
        $writer = app(ThreadWriter::class);
        $titles = ThreadWriter::titles();
        $thread = $writer->check($writer->write($run, $categories, $reports, $titles, $rejected), $categories, $reports, $titles);
        if (is_string($thread)) {
            $run->remember(['rejected' => [...$rejected, $thread]]);
            throw AiException::transient('rejected', "The thread was not posted. {$thread}");
        }

        $post = app(PublishAutomatedThread::class)->handle($run, $author, $thread) ?? throw new RunStopped;
        BlogGenerationLog::write('forum_posted', "Forum thread posted: {$post->title}", $run);

        return null;
    }

    /** @return list<array<string, mixed>> reports with enough text to write from */
    private function reports(): array
    {
        $items = app(TrendRadar::class)->latest()['items'];

        return array_slice(array_values(array_filter($items, fn ($i) => mb_strlen($i['summary']) >= (int) config('blog.trends.min_summary_chars'))), 0, 40);
    }
}
