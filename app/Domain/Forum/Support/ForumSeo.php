<?php

namespace App\Domain\Forum\Support;

use App\Domain\Forum\Models\ForumComment;
use App\Domain\Forum\Models\ForumPost;
use App\Models\User;
use App\Support\Seo\PageTitle;
use App\Support\Seo\SeoMeta;
use Illuminate\Support\Str;

/**
 * SEO for forum pages: `seo` props for the topic feeds and thread pages (read by SeoMeta), the
 * DiscussionForumPosting schema, and the rule for threads too thin to index or list in the sitemap.
 * Breadcrumb URLs are paths: the page shows them as links and SeoMeta turns them into absolute URLs.
 */
final class ForumSeo
{
    /** A thread with less text than this, no replies and no media adds nothing for searchers. */
    public const THIN_TEXT_CHARS = 40;

    /** Top replies included as `comment` in the thread schema. */
    public const SCHEMA_COMMENTS = 5;

    public static function isThin(string $plainBody, int $commentsCount, bool $hasMedia): bool
    {
        return $commentsCount === 0 && ! $hasMedia && mb_strlen($plainBody) < self::THIN_TEXT_CHARS;
    }

    /** The same rule for a stored thread. */
    public static function isThinPost(ForumPost $post): bool
    {
        $hasMedia = filled($post->image_url) || filled($post->video_url) || filled($post->link_url) || ForumBody::firstImage((string) $post->body) !== null;

        return self::isThin(ForumBody::plainText((string) $post->body), (int) $post->comments_count, $hasMedia);
    }

    /**
     * @param  array{name: string, slug: string, description: ?string}|null  $topic
     * @return array<string, mixed>
     */
    public static function forFeed(?array $topic, int $page, int $total, bool $filtered): array
    {
        $path = $topic ? '/forum/t/'.$topic['slug'] : '/forum';
        $title = $topic ? PageTitle::fit($topic['name'].' discussions') : 'Community Forum for AI & SaaS Founders';
        if ($page > 1) {
            $title .= " (page {$page})";
        }

        $crumbs = [['name' => 'Home', 'url' => '/'], ['name' => 'Community', 'url' => '/forum']];
        if ($topic) {
            $crumbs[] = ['name' => $topic['name'], 'url' => $path];
        }

        return [
            'title' => $title,
            'description' => $topic['description'] ?? null
                ?: ($topic
                    ? "Discussions about {$topic['name']} from founders and builders in the community."
                    : 'Discuss AI tools, workflows, launches and feedback with founders and builders.'),
            'canonical' => url($path).($page > 1 ? '?page='.$page : ''),
            // Empty topics and filtered views (founder badge) are thin duplicates of the main feed.
            'noindex' => $total === 0 || $filtered,
            'breadcrumbs' => $crumbs,
        ];
    }

    /**
     * @param  iterable<ForumComment>  $comments  visible comments of the thread, already loaded with their authors
     * @return array<string, mixed>
     */
    public static function forThread(ForumPost $post, iterable $comments, ?string $image): array
    {
        $canonical = url('/forum/'.$post->slug);
        $text = ForumBody::plainText((string) $post->body);
        $crumbs = [['name' => 'Home', 'url' => '/'], ['name' => 'Community', 'url' => '/forum']];
        if ($post->topic) {
            $crumbs[] = ['name' => $post->topic->name, 'url' => '/forum/t/'.$post->topic->slug];
        }
        $crumbs[] = ['name' => $post->title, 'url' => '/forum/'.$post->slug];

        $hasMedia = $image !== null || filled($post->video_url) || filled($post->link_url);

        return [
            // The heading keeps the full title; threads opened with a long tagline are too long for search results.
            'title' => PageTitle::extend(PageTitle::fit($post->title), ($post->topic?->name ?? 'Community').' discussion'),
            'description' => $text !== '' ? Str::limit($text, SeoMeta::DESCRIPTION_MAX - 1, '…') : 'A discussion in the community forum.',
            'canonical' => $canonical,
            'type' => 'article',
            'image' => $image,
            'noindex' => self::isThin($text, (int) $post->comments_count, $hasMedia),
            'breadcrumbs' => $crumbs,
            'json_ld' => [self::discussionPosting($post, $text, $comments, $canonical, $image)],
        ];
    }

    /**
     * schema.org DiscussionForumPosting with reply/upvote counts and the top replies.
     *
     * @param  iterable<ForumComment>  $comments
     * @return array<string, mixed>
     */
    public static function discussionPosting(ForumPost $post, string $text, iterable $comments, string $canonical, ?string $image): array
    {
        $top = [];
        foreach ($comments as $c) {
            if ($c->parent_id === null) {
                $top[] = $c;
            }
        }
        usort($top, fn ($a, $b) => [(int) $b->score, $a->created_at?->getTimestamp() ?? 0] <=> [(int) $a->score, $b->created_at?->getTimestamp() ?? 0]);

        $schema = [
            '@context' => 'https://schema.org',
            '@type' => 'DiscussionForumPosting',
            '@id' => $canonical.'#post',
            'mainEntityOfPage' => $canonical,
            'url' => $canonical,
            'headline' => Str::limit((string) $post->title, 110, '…'),
            'text' => Str::limit($text, 5000, '…'),
            'datePublished' => $post->created_at?->toIso8601String(),
            'dateModified' => ($post->content_updated_at ?? $post->created_at)?->toIso8601String(),
            'author' => self::person($post->author),
            'interactionStatistic' => [
                self::counter('https://schema.org/CommentAction', (int) $post->comments_count),
                self::counter('https://schema.org/LikeAction', max(0, (int) $post->score)),
            ],
        ];

        if ($image !== null) {
            $schema['image'] = preg_match('#^https?://#', $image) ? $image : url($image);
        }
        if ($post->topic) {
            $schema['articleSection'] = $post->topic->name;
        }

        $schema['comment'] = array_map(fn (ForumComment $c) => array_filter([
            '@type' => 'Comment',
            'text' => Str::limit(ForumBody::plainText((string) $c->body), 1000, '…'),
            'datePublished' => $c->created_at?->toIso8601String(),
            'author' => self::person($c->author),
            'upvoteCount' => max(0, (int) $c->score),
            'url' => $canonical.'#comment-'.$c->id,
        ], fn ($v) => $v !== null && $v !== ''), array_slice($top, 0, self::SCHEMA_COMMENTS));

        return array_filter($schema, fn ($v) => $v !== null && $v !== []);
    }

    /** @return array<string, string> */
    private static function person(?User $user): array
    {
        if (! $user) {
            return ['@type' => 'Person', 'name' => 'Deleted user'];
        }

        $username = $user->profile?->username;

        return array_filter([
            '@type' => 'Person',
            'name' => $user->profile?->display_name ?: $user->name,
            'url' => $username ? url('/u/'.$username) : null,
        ]);
    }

    /** @return array<string, mixed> */
    private static function counter(string $type, int $count): array
    {
        return ['@type' => 'InteractionCounter', 'interactionType' => $type, 'userInteractionCount' => $count];
    }
}
