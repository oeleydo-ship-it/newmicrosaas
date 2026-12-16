<?php

namespace App\Console\Commands;

use App\Domain\Admin\Services\Settings;
use App\Domain\Content\Models\BlogPost;
use App\Domain\Content\Services\AutoBlogGenerator;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;

/**
 * Promotes due scheduled blog posts and, when Auto-Blog is enabled in Admin,
 * automatically generates a new SEO-optimized post on the configured cadence.
 */
class AutoGenerateBlogCommand extends Command
{
    protected $signature = 'blog:auto-generate {--force : Generate a post immediately even if cadence has not elapsed}';

    protected $description = 'Publish scheduled blog posts and auto-generate SEO blog posts when enabled';

    public function handle(Settings $settings, AutoBlogGenerator $generator): int
    {
        $promoted = BlogPost::publishDueScheduled();
        if ($promoted > 0) {
            $this->info("Published {$promoted} scheduled blog post(s).");
        }

        $force = (bool) $this->option('force');
        $enabled = filter_var($settings->get('autoblog_enabled', false), FILTER_VALIDATE_BOOLEAN);

        if (! $enabled && ! $force) {
            $this->line('Auto-blog is disabled.');

            return self::SUCCESS;
        }

        $frequency = (string) $settings->get('autoblog_frequency', 'weekly');
        $lastRunRaw = (string) $settings->get('autoblog_last_run_at', '');

        if (! $force && $lastRunRaw !== '') {
            try {
                $lastRun = CarbonImmutable::parse($lastRunRaw);
                $minHours = match ($frequency) {
                    'daily' => 23,
                    'every_3_days' => 71,
                    default => 167, // weekly
                };
                if ($lastRun->diffInHours(CarbonImmutable::now()) < $minHours) {
                    $this->line("Auto-blog cadence ({$frequency}) not yet due.");

                    return self::SUCCESS;
                }
            } catch (\Throwable) {
                // ignore malformed timestamp and proceed
            }
        }

        // Pop the next queued topic if configured, rotating it to the bottom of the queue.
        $rawTopics = (string) $settings->get('autoblog_topics', '');
        $topics = array_values(array_filter(array_map('trim', preg_split('/\r?\n/', $rawTopics) ?: [])));
        $topic = null;
        if ($topics !== []) {
            $topic = array_shift($topics);
            $topics[] = $topic;
            $settings->set('autoblog_topics', implode("\n", $topics));
        }

        $post = $generator->generate([
            'topic' => $topic,
            'format' => (string) $settings->get('autoblog_format', 'roundup'),
            'tone' => (string) $settings->get('autoblog_tone', 'authoritative and practical'),
            'auto_publish' => filter_var($settings->get('autoblog_auto_publish', false), FILTER_VALIDATE_BOOLEAN),
        ]);

        $settings->set('autoblog_last_run_at', now()->toIso8601String());

        $this->info("Generated SEO blog post #{$post->id}: {$post->title} (SEO score: {$post->seo_score}/100, status: {$post->status}).");

        return self::SUCCESS;
    }
}
