<?php

namespace App\Domain\Content\Jobs;

use App\Domain\Content\Automation\Ai\AiGateway;
use App\Domain\Content\Automation\Ai\RunStopped;
use App\Domain\Content\Automation\ArticleWriter;
use App\Domain\Content\Automation\GenerationRuns;
use App\Domain\Content\Enums\BlogScheduleStatus;
use App\Domain\Content\Models\BlogAutomationSettings;
use App\Domain\Content\Models\BlogGenerationLog;
use App\Domain\Content\Models\BlogGenerationRun;
use App\Domain\Extraction\Services\ImageOptimizer;
use Illuminate\Support\Facades\Storage;

/** The featured image. An article is still good without one, so giving up here does not stop it. */
class GenerateFeaturedImageJob extends BlogPipelineJob
{
    public const STAGE = 'image';

    protected function work(BlogGenerationRun $run): ?string
    {
        $this->schedule($run, BlogScheduleStatus::Optimizing);
        $post = $run->post()->first() ?? throw new RunStopped;
        $settings = BlogAutomationSettings::current();
        if (filled($post->cover_image_url) || $settings->image_provider === 'none') {
            return 'validate';
        }
        $model = $settings->image_model ?: (string) array_key_first(config("blog.providers.{$settings->image_provider}.image_models"));
        $bytes = app(AiGateway::class)->image($run, $settings->image_provider, $model, ArticleWriter::imagePrompt($post->title, $run->state['image_scene'] ?? $post->title));

        // Same storage, format and URL as images uploaded in the editor.
        $image = app(ImageOptimizer::class)->optimize($bytes, 'og-image');
        $name = 'img-'.bin2hex(random_bytes(8)).'.webp';
        Storage::disk((string) config('screenshots.disk', 'local'))->put("blog/{$name}", $image->bytes);
        $post->cover_image_url = "/media/blog/{$name}";
        OptimizeBlogSEOJob::score($post);
        $post->save();
        BlogGenerationLog::write('image', 'Featured image created.', $run);

        return 'validate';
    }

    protected function giveUp(BlogGenerationRun $run, string $code, string $message, bool $retryable, GenerationRuns $runs): ?string
    {
        BlogGenerationLog::write('image_failed', 'Continuing without a featured image: '.$message, $run, context: ['code' => $code], level: 'warning');

        return 'validate';
    }
}
