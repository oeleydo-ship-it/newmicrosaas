<?php

namespace App\Domain\Content\Automation\Ai;

use App\Domain\Admin\Services\Settings;
use App\Domain\Content\Models\BlogAutomationSettings;
use App\Domain\Content\Models\BlogGenerationRun;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Sleep;

/** The one way blog code talks to an AI provider: fresh key, rate limit, budget, call, bookkeeping, checked answer. */
class AiGateway
{
    public function __construct(private readonly BudgetLedger $ledger) {}

    /** Read at call time: long-running workers must notice a key that was changed in the admin. */
    public static function apiKey(string $provider): string
    {
        $definition = config("blog.providers.{$provider}");
        if (! is_array($definition)) {
            return '';
        }
        $stored = app(Settings::class)->get($definition['setting']);

        return trim(is_string($stored) && trim($stored) !== '' ? $stored : (string) config($definition['config']));
    }

    /**
     * @param  array<string, mixed>  $schema
     * @return array<string, mixed>
     */
    public function json(BlogGenerationRun $run, string $operation, string $system, string $prompt, array $schema): array
    {
        // A run that was queued or failed before the site AI was changed continues with the current one.
        if ($run->provider === 'openai' && $run->model !== $model = BlogAutomationSettings::siteModel()) {
            $run->update(['model' => $model]);
        }
        $maxTokens = (int) config('blog.http.max_output_tokens');
        $price = BudgetLedger::textPrice(BlogAutomationSettings::current(), $run->provider, $run->model);
        $cost = fn (int $in, int $out): ?int => $price === null ? null : (int) ceil(($in * $price['input'] + $out * $price['output']) / 1_000_000);
        // Roughly four bytes make a token; counting two keeps the reservation above the real cost in every language.
        $maxInput = (int) ceil(strlen($system.$prompt.json_encode($schema)) / 2) + 500;

        $response = $this->call($run, $run->provider, $run->model, $operation, $cost($maxInput, $maxTokens),
            fn (Provider $p, string $key) => $p->text(new AiRequest($run->model, $system, $prompt, $schema, $maxTokens, $operation), $key),
            fn (AiResponse $r) => $cost($r->inputTokens, $r->outputTokens));

        if ($response->finish === AiResponse::REFUSED) {
            throw AiException::permanent('refused', 'The AI provider declined to write about this topic.');
        }
        if ($response->finish === AiResponse::TRUNCATED) {
            throw AiException::transient('truncated', 'The AI answer was cut off at the output limit.');
        }
        $data = json_decode((string) preg_replace('/^\s*```(?:json)?\s*|\s*```\s*$/i', '', $response->content), true);
        foreach ($schema['required'] ?? [] as $key) {
            if (! is_array($data) || ! array_key_exists($key, $data)) {
                throw AiException::transient('invalid_output', 'The AI answer did not have the requested structure.');
            }
        }

        return $data;
    }

    /** @return string image bytes */
    public function image(BlogGenerationRun $run, string $provider, string $model, string $prompt): string
    {
        $price = config('blog.providers')[$provider]['image_models'][$model] ?? null;
        $response = $this->call($run, $provider, $model, 'image', $price['reserve'] ?? null,
            fn (Provider $p, string $key) => $p->image($model, $prompt, $key),
            fn (AiResponse $r) => match (true) {
                $price === null => null,
                isset($price['image']) => $price['image'],
                $r->inputTokens + $r->outputTokens === 0 => $price['reserve'], // no usage reported: count the maximum
                default => (int) ceil(($r->inputTokens * $price['input'] + $r->outputTokens * $price['output']) / 1_000_000),
            });
        if ($response->finish === AiResponse::REFUSED) {
            throw AiException::permanent('refused', 'The AI provider declined to draw this image.');
        }

        return $response->content !== '' ? $response->content : throw AiException::transient('invalid_output', 'The AI provider returned no image.');
    }

    /**
     * @param  callable(Provider, string): AiResponse  $send
     * @param  callable(AiResponse): ?int  $cost
     */
    private function call(BlogGenerationRun $run, string $provider, string $model, string $operation, ?int $maxCost, callable $send, callable $cost): AiResponse
    {
        if (! BlogGenerationRun::query()->whereKey($run->id)->active()->exists()) {
            throw new RunStopped;
        }
        $key = self::apiKey($provider);
        if ($key === '') {
            throw AiException::permanent('not_configured', 'No API key is set for '.config("blog.providers.{$provider}.label", $provider).'. Add it in the AI settings.');
        }
        $this->waitForTurn($provider);

        $usage = $this->ledger->reserve($run, $provider, $model, $operation, $maxCost);
        try {
            $response = $send($this->provider($provider), $key);
        } catch (AiException $e) {
            $this->ledger->close($usage, $e->billing);
            throw $e;
        } catch (\Throwable $e) {
            $this->ledger->close($usage, AiException::BILLING_UNKNOWN);
            throw $e;
        }
        $this->ledger->settle($usage, $run, $response, $cost($response));

        return $response;
    }

    private function provider(string $name): Provider
    {
        return app(match ($name) {
            'openai' => OpenAiProvider::class,
            'anthropic' => AnthropicProvider::class,
            'gemini' => GeminiProvider::class,
        });
    }

    private function waitForTurn(string $provider): void
    {
        $limit = max(1, (int) config("blog.http.requests_per_minute.{$provider}"));
        $waited = 0;
        while (! RateLimiter::attempt("blog-ai:{$provider}", $limit, fn () => true, 60)) {
            $wait = max(1, RateLimiter::availableIn("blog-ai:{$provider}"));
            if (($waited += $wait) > (int) config('blog.http.rate_limit_wait_seconds')) {
                throw AiException::transient('rate_limited', 'Our own request limit for this provider is reached.', 60);
            }
            Sleep::for($wait)->seconds();
        }
    }
}
