<?php

namespace Tests\Support;

use App\Domain\Admin\Services\Settings;
use App\Domain\Content\Models\BlogAutomationSettings;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;
use Illuminate\Support\Str;

/** Answers the provider's HTTP API like a model would, so that tests run the real pipeline from prompt to publication. */
final class FakeBlogAi
{
    /** @var list<string> operations in the order they were requested */
    public array $calls = [];

    /** @var array<string, callable(array, int): mixed> per operation: return data, or a response to send as it is */
    public array $override = [];

    private int $topic = 0;

    public static function install(array $settings = []): self
    {
        $fake = new self;
        Sleep::fake();
        Http::preventStrayRequests();
        Http::fake(['api.openai.com/*' => fn (Request $r) => $fake->answer($r)]);
        app(Settings::class)->set('openai_api_key', 'sk-test-secret-key', secret: true);
        app(Settings::class)->set('ai_model', 'gpt-6.2-sol');
        config(['blog.http.requests_per_minute.openai' => 10000]);
        BlogAutomationSettings::current()->update($settings + ['trends_enabled' => false, 'enabled' => true, 'enabled_at' => now(), 'mode' => 'scheduled', 'timezone' => 'UTC']);

        return $fake;
    }

    public function count(string $operation): int
    {
        return count(array_keys($this->calls, $operation));
    }

    private function answer(Request $request): mixed
    {
        $body = $request->data();
        $operation = $body['response_format']['json_schema']['name'] ?? 'image';
        $this->calls[] = $operation;
        $prompt = $body['messages'][1]['content'] ?? '';
        if (isset($this->override[$operation])) {
            $result = ($this->override[$operation])($body, $this->count($operation));
            if ($result !== null && ! is_array($result)) {
                return $result;
            }
        }
        $data = $result ?? match ($operation) {
            'topics' => ['topics' => array_map(fn () => $this->topic(), range(1, 12))],
            'trends' => ['topics' => []],
            'outline' => $this->outline($prompt),
            'write' => ['markdown' => $this->text($prompt)],
            'expand' => ['markdown' => "## One more useful angle\n\n".self::prose(500)],
            'revise' => ['markdown' => self::article()],
            'section' => ['markdown' => "## A fresh heading\n\n".self::prose(120)],
            'seo' => $this->seo($prompt),
            'forum_thread' => self::thread(),
            'review' => ['relevance' => 92, 'issues' => []],
        };

        return self::reply($data);
    }

    public static function reply(array $data, int $in = 1000, int $out = 2000): mixed
    {
        return Http::response(['choices' => [['finish_reason' => 'stop', 'message' => ['content' => json_encode($data)]]], 'usage' => ['prompt_tokens' => $in, 'completion_tokens' => $out]]);
    }

    public static function error(int $status, string $code = '', array $headers = []): mixed
    {
        return Http::response(['error' => ['code' => $code, 'message' => 'Fake failure for sk-test-secret-key']], $status, $headers);
    }

    /** @return array<string, mixed> */
    private function topic(): array
    {
        $words = self::words(4);
        $this->topic++;

        return ['title' => ucfirst(implode(' ', $words)).' '.Str::random(6), 'primary_keyword' => $words[0].' '.$words[1].' '.Str::lower(Str::random(4)), 'secondary_keywords' => [], 'format' => 'guide', 'category' => 'Guides', 'angle' => 'A practical view.', 'relevance' => 70];
    }

    /** @return array<string, mixed> */
    public static function thread(array $with = []): array
    {
        return $with + ['category' => 'general', 'title' => 'Is a free plan worth it '.Str::random(6).' '.Str::random(6).'?', 'body' => self::prose(90)."\n\nWhat worked for your team?", 'reports' => []];
    }

    /** @return array<string, mixed> */
    private function outline(string $prompt): array
    {
        preg_match('/^Topic: (.+)$/m', $prompt, $topic);
        preg_match('/^Primary keyword: (.+)$/m', $prompt, $keyword);
        $keyword = str_starts_with($keyword[1] ?? '', 'choose') || ! isset($keyword[1]) ? 'simple software' : $keyword[1];

        return ['title' => Str::limit(trim($topic[1] ?? 'Topic'), 60, ''), 'primary_keyword' => $keyword, 'secondary_keywords' => ['small teams'], 'category' => 'Guides', 'tags' => ['Software', 'Teams', 'Workflow'], 'search_intent' => 'Learn',
            'outline' => array_map(fn ($i) => ['heading' => "Part {$i} of the plan", 'subheadings' => [], 'points' => ['a']], range(1, 6))];
    }

    private function text(string $prompt): string
    {
        preg_match('/^Primary keyword: (.+)$/m', $prompt, $keyword);
        preg_match_all('/"heading": "([^"]+)"/', $prompt, $headings);
        $out = str_contains($prompt, 'Start with an introduction') ? "This guide explains {$keyword[1]} in plain words. ".self::prose(60)."\n\n" : '';
        foreach ($headings[1] as $heading) {
            $out .= "## {$heading}\n\n".self::prose(290)."\n\n";
        }

        return $out;
    }

    /** @return array<string, mixed> */
    private function seo(string $prompt): array
    {
        preg_match('/^Working title: (.+)$/m', $prompt, $title);
        preg_match('/^Primary keyword: (.+)$/m', $prompt, $keyword);

        return ['title' => $title[1], 'meta_title' => Str::limit("{$keyword[1]}: a practical guide for small teams", 60, ''), 'meta_description' => "Learn how {$keyword[1]} helps small teams work better, what to look for, and how to choose a tool that fits the way you work.",
            'slug' => Str::slug($keyword[1]), 'excerpt' => "A practical guide to {$keyword[1]}.", 'secondary_keywords' => ['small teams'], 'category' => 'Guides', 'tags' => ['Software', 'Teams'],
            'image_alt' => 'A tidy desk with a laptop', 'image_scene' => 'A tidy desk', 'related_heading' => 'Keep reading', 'faq' => [['question' => 'Who is this for?', 'answer' => 'It is for small teams.'], ['question' => 'Is it hard?', 'answer' => 'No, it is not.']]];
    }

    public static function article(int $sections = 6): string
    {
        return implode("\n\n", array_map(fn ($i) => "## Section number {$i}\n\n".self::prose(290), range(1, $sections)));
    }

    /** Short, readable, random sentences: long enough to pass, never the same twice. */
    public static function prose(int $words): string
    {
        $out = [];
        for ($n = 0; $n < $words; $n += 9) {
            $out[] = ucfirst(implode(' ', self::words(9))).'.';
        }

        return implode("\n\n", array_map(fn ($c) => implode(' ', $c), array_chunk($out, 5)));
    }

    /** @return list<string> */
    private static function words(int $count): array
    {
        $pool = ['team', 'work', 'plan', 'tool', 'time', 'note', 'list', 'goal', 'task', 'page', 'chart', 'form', 'mail', 'chat', 'code', 'test', 'build', 'ship', 'sell', 'learn', 'write', 'read', 'share', 'track', 'find', 'keep', 'save', 'send', 'move', 'open', 'close', 'start', 'small', 'clear', 'quick', 'good', 'new', 'smart', 'calm', 'bright', 'price', 'store', 'client', 'maker', 'market', 'design', 'data', 'cloud', 'phone', 'budget', 'draft', 'story', 'brand', 'launch', 'value', 'habit', 'focus', 'week', 'month', 'answer', 'question', 'garden', 'river', 'window'];

        return array_map(fn () => $pool[random_int(0, count($pool) - 1)], range(1, $count));
    }
}
