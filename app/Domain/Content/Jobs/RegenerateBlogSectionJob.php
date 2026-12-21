<?php

namespace App\Domain\Content\Jobs;

use App\Domain\Content\Automation\Ai\AiException;
use App\Domain\Content\Automation\Ai\RunStopped;
use App\Domain\Content\Automation\ArticleBrief;
use App\Domain\Content\Automation\ArticleHtml;
use App\Domain\Content\Automation\ArticleValidator;
use App\Domain\Content\Automation\ArticleWriter;
use App\Domain\Content\Models\BlogAutomationSettings;
use App\Domain\Content\Models\BlogGenerationRun;
use App\Domain\Content\Models\BlogPost;
use Illuminate\Support\Facades\DB;

/** Rewrites one section on an editor's request. The rest of the article is not touched. */
class RegenerateBlogSectionJob extends BlogPipelineJob
{
    public const STAGE = 'section';

    protected function work(BlogGenerationRun $run): ?string
    {
        $post = $run->post()->first() ?? throw new RunStopped;
        $brief = ArticleBrief::for(BlogAutomationSettings::current(), $post->schedule);
        // Posts written in Markdown are converted, as the editor does when they are saved there.
        $content = self::html($post);
        $sections = ArticleHtml::sections($content);
        $index = (int) $run->state['section'];
        if ($run->state['hash'] !== sha1($post->content) || ! isset($sections[$index])) {
            throw AiException::permanent('changed', 'The article was edited in the meantime. Start again from the current version.');
        }

        $markdown = app(ArticleWriter::class)->section($run, $brief, $post->title, (string) $post->focus_keyword, $sections[$index]['heading'], $sections[$index]['html'], $content, (string) ($run->state['instructions'] ?? ''));
        [$new] = app(ArticleHtml::class)->cleanLinks(ArticleHtml::fromMarkdown($markdown), $brief->trustedLinks());
        if (ArticleHtml::words($new) < 15) {
            throw AiException::transient('invalid_output', 'The AI provider returned almost no text.');
        }
        if ($sections[$index]['heading'] !== null && ! preg_match('/^\s*<h2\b/i', $new)) {
            $new = '<h2>'.e($sections[$index]['heading']).'</h2>'.$new;
        }
        $sections[$index]['html'] = $new;

        DB::transaction(function () use ($run, $post, $sections, $brief) {
            $current = BlogPost::query()->lockForUpdate()->find($post->id) ?? throw new RunStopped;
            if (sha1($current->content) !== $run->state['hash']) {
                throw AiException::permanent('changed', 'The article was edited in the meantime. Start again from the current version.');
            }
            $before = $current->status === 'published' ? ArticleValidator::failures(app(ArticleValidator::class)->check($current, $brief)) : [];
            $current->content = implode("\n", array_column($sections, 'html'));
            // A live article must not become worse without anyone looking.
            if ($current->status === 'published' && ($new = array_diff(ArticleValidator::failures(app(ArticleValidator::class)->check($current, $brief)), $before)) !== []) {
                throw AiException::permanent('quality', 'The new section was not applied to the published article: '.implode(' ', $new));
            }
            OptimizeBlogSEOJob::score($current);
            $current->save();
        });

        return null;
    }

    public static function html(BlogPost $post): string
    {
        $content = (string) $post->content;

        return \App\Support\Security\HtmlSanitizer::looksLikeHtml($content) ? $content : ArticleHtml::fromMarkdown($content);
    }
}
