<?php

namespace App\Domain\Content\Automation;

use App\Domain\Content\Models\BlogAutomationSettings;
use App\Domain\Content\Models\BlogPost;
use App\Domain\Content\Models\BlogTopic;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;

/** The list of article ideas: no duplicates in, the most useful one out. */
class TopicBacklog
{
    /**
     * @param  array<string, mixed>  $data
     * @return BlogTopic|null null when the same or nearly the same subject is already planned or written
     */
    public function add(array $data, string $source, ?User $user = null): ?BlogTopic
    {
        $title = trim(Str::limit(trim((string) preg_replace('/\s+/', ' ', strip_tags((string) $data['title']))), 240, ''));
        $keyword = trim(Str::limit(trim((string) ($data['primary_keyword'] ?? '')), 120, ''));
        if ($title === '' || $this->duplicate($title, $keyword) !== null) {
            return null;
        }
        $relevance = max(0, min(100, (int) ($data['relevance'] ?? 60)));
        $topic = [
            'title' => $title, 'primary_keyword' => $keyword ?: null,
            'secondary_keywords' => array_slice(array_values(array_filter(array_map(fn ($k) => trim((string) $k), $data['secondary_keywords'] ?? []))), 0, 10),
            'format' => in_array($data['format'] ?? '', BlogTopic::FORMATS, true) ? $data['format'] : 'guide',
            'category' => trim(Str::limit((string) ($data['category'] ?? ''), 80, '')) ?: null, 'angle' => trim(Str::limit((string) ($data['angle'] ?? ''), 1000, '')) ?: null,
            'source' => $source, 'status' => 'backlog', 'relevance' => $relevance,
            'search_volume' => $data['search_volume'] ?? null, 'keyword_difficulty' => $data['keyword_difficulty'] ?? null, 'created_by' => $user?->id,
        ];
        if (($data['sources'] ?? []) !== []) {
            $topic += ['sources' => $data['sources'], 'trend' => TrendRadar::strength($data['sources']), 'expires_at' => now()->addDays((int) config('blog.trends.keep_days'))];
        }
        $topic['priority'] = (int) ($data['priority'] ?? $this->priority($topic));

        // The unique fingerprint settles two simultaneous additions.
        $created = BlogTopic::query()->firstOrCreate(['fingerprint' => TextSimilarity::fingerprint($title)], $topic);

        return $created->wasRecentlyCreated ? $created : null;
    }

    /** The title it collides with, if any. Rejected topics count too: they were turned down on purpose. */
    public function duplicate(string $title, string $keyword = '', ?int $exceptTopic = null): ?string
    {
        $fingerprint = TextSimilarity::fingerprint($title);
        $limit = (float) config('blog.quality.topic_similarity');
        $rows = BlogTopic::query()->when($exceptTopic, fn ($q) => $q->whereKeyNot($exceptTopic))->toBase()->select(['title', 'primary_keyword as keyword'])
            ->unionAll(BlogPost::query()->toBase()->select(['title', 'focus_keyword as keyword']))->get();
        foreach ($rows as $row) {
            if (TextSimilarity::fingerprint($row->title) === $fingerprint || TextSimilarity::score($row->title, $title) >= $limit
                || ($keyword !== '' && mb_strtolower(trim((string) $row->keyword)) === mb_strtolower($keyword))) {
                return $row->title;
            }
        }

        return null;
    }

    /** Relevance, plus how much a subject is in the news, target keywords, categories with few articles, and keyword figures an admin entered. */
    private function priority(array $topic): int
    {
        $score = (float) $topic['relevance'];
        $text = $topic['title'].' '.$topic['primary_keyword'].' '.implode(' ', $topic['secondary_keywords']);
        foreach (BlogAutomationSettings::current()->target_keywords ?? [] as $target) {
            if (ArticleBrief::occurrences((string) $target, $text) > 0) {
                $score += 15;
                break;
            }
        }
        if (isset($topic['trend'])) {
            $score += 20 + $topic['trend'] / 4; // soon out of date, so ahead of lasting subjects
        }
        if ($topic['category'] !== null) {
            $score += max(0, 10 - 2 * BlogPost::query()->whereRaw('lower(category) = ?', [mb_strtolower($topic['category'])])->count());
        }
        if ($topic['search_volume'] !== null) {
            $score += min(20, 5 * log10(1 + (int) $topic['search_volume']));
        }
        if ($topic['keyword_difficulty'] !== null) {
            $score -= (int) $topic['keyword_difficulty'] / 5;
        }

        return (int) max(0, min(200, round($score)));
    }

    /** Take the best topic. Call inside a transaction: the row stays locked and other workers skip it. */
    public function take(): ?BlogTopic
    {
        while ($topic = $this->open()->orderByDesc('priority')->orderByDesc('relevance')->orderBy('id')->lock('for update skip locked')->first()) {
            // Something similar may have been written by hand since the topic was added.
            $written = BlogPost::query()->pluck('title')->first(fn (string $t) => TextSimilarity::fingerprint($t) === $topic->fingerprint
                || TextSimilarity::score($t, $topic->title) >= (float) config('blog.quality.topic_similarity'));
            if ($written === null) {
                $topic->update(['status' => 'in_use']);

                return $topic;
            }
            $topic->update(['status' => 'duplicate']);
        }

        return null;
    }

    public function count(): int
    {
        return $this->open()->count();
    }

    /** News nobody wrote about in time. */
    public function expire(): void
    {
        BlogTopic::query()->where('status', 'backlog')->where('expires_at', '<=', now())->update(['status' => 'expired', 'updated_at' => now()]);
    }

    /** @return Builder<BlogTopic> */
    private function open(): Builder
    {
        return BlogTopic::query()->where('status', 'backlog')->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now()));
    }

    /** @return list<string> titles a new proposal must not repeat, newest first */
    public function taken(int $limit = 400): array
    {
        return [...BlogPost::query()->latest('id')->limit($limit)->pluck('title')->all(), ...BlogTopic::query()->latest('id')->limit($limit)->pluck('title')->all()];
    }

    /** @return list<string> "Category: n", fewest first */
    public function coverage(): array
    {
        $counts = BlogPost::query()->whereNotNull('category')->toBase()->selectRaw('category, count(*) as n')->groupBy('category')->pluck('n', 'category')->all();
        foreach (BlogAutomationSettings::current()->categories ?? [] as $category) {
            $counts[$category] ??= 0;
        }
        asort($counts);

        return array_map(fn ($c, $n) => "{$c}: {$n}", array_keys($counts), $counts);
    }
}
