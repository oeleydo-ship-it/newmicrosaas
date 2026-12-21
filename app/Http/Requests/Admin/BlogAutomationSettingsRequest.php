<?php

namespace App\Http\Requests\Admin;

use App\Domain\Content\Models\BlogAutomationSettings;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class BlogAutomationSettingsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->hasAnyRole(['super_admin']);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $providers = array_keys(config('blog.providers'));
        $time = 'regex:/^([01]\d|2[0-3]):[0-5]\d$/';

        return [
            'enabled' => ['required', 'boolean'],
            'mode' => ['required', Rule::in(BlogAutomationSettings::MODES)],
            'provider' => ['required', Rule::in($providers)],
            'model' => ['nullable', 'string', 'max:100', 'regex:/^[A-Za-z0-9._:\/\-]+$/'],
            'custom_input_price' => ['nullable', 'numeric', 'min:0', 'max:1000', 'required_with:custom_output_price'],
            'custom_output_price' => ['nullable', 'numeric', 'min:0', 'max:1000', 'required_with:custom_input_price'],
            'image_provider' => ['required', Rule::in(['none', 'openai', 'gemini'])],
            'image_model' => ['nullable', 'string', 'max:100', function (string $attribute, mixed $value, Closure $fail) {
                if ($this->input('image_provider') !== 'none' && ! array_key_exists((string) $value, config('blog.providers.'.$this->input('image_provider').'.image_models', []))) {
                    $fail('Choose one of the listed image models.');
                }
            }],
            'api_keys' => ['sometimes', 'array:'.implode(',', $providers)],
            'api_keys.*' => ['nullable', 'string', 'max:255', 'regex:/^\S+$/'],
            'niche' => ['nullable', 'string', 'max:1000'],
            'audience' => ['nullable', 'string', 'max:1000'],
            'writing_style' => ['nullable', 'string', 'max:500'],
            'brand_voice' => ['nullable', 'string', 'max:2000'],
            'language' => ['required', 'string', 'max:40'],
            'min_words' => ['required', 'integer', 'min:300', 'max:4000'],
            'max_words' => ['required', 'integer', 'gte:min_words', 'max:5000'],
            'target_keywords' => ['array', 'max:100'],
            'target_keywords.*' => ['string', 'max:120'],
            'categories' => ['array', 'max:30'],
            'categories.*' => ['string', 'max:80'],
            'topics_to_avoid' => ['array', 'max:100'],
            'topics_to_avoid.*' => ['string', 'max:120'],
            'seo_enabled' => ['required', 'boolean'],
            'trends_enabled' => ['required', 'boolean'],
            'trend_focus' => ['nullable', 'string', 'max:1000'],
            'articles_per_period' => ['required', 'integer', 'min:1', 'max:'.($this->input('period') === 'week' ? 70 : 10)],
            'period' => ['required', Rule::in(['day', 'week'])],
            'week_days' => ['array', 'required_if:period,week', 'max:7'],
            'week_days.*' => ['integer', 'between:1,7', 'distinct'],
            'generation_time' => ['required', $time],
            // Every article of a day needs a publication time of its own.
            'publish_times' => ['required', 'array', 'max:10', function (string $attribute, mixed $value, Closure $fail) {
                $days = $this->input('period') === 'week' ? max(1, count((array) $this->input('week_days'))) : 1;
                $perDay = (int) ceil((int) $this->input('articles_per_period') / $days);
                if ($this->input('mode') === BlogAutomationSettings::SCHEDULED && count(array_unique((array) $value)) < $perDay) {
                    $fail("Add at least {$perDay} different publishing times, one for each article of a day.");
                }
            }],
            'publish_times.*' => ['string', $time],
            'timezone' => ['required', 'timezone'],
            'monthly_budget' => ['nullable', 'numeric', 'min:0', 'max:100000'],
            'daily_article_limit' => ['required', 'integer', 'between:1,50'],
            'monthly_article_limit' => ['required', 'integer', 'between:1,1000'],
            'max_concurrent' => ['required', 'integer', 'between:1,5'],
            'catch_up_enabled' => ['required', 'boolean'],
            'catch_up_max_age_hours' => ['required', 'integer', 'between:1,168'],
            'catch_up_max_articles' => ['required', 'integer', 'between:0,20'],
        ];
    }

    /** @return array<string, mixed> validated values as the table stores them */
    public function settings(): array
    {
        $data = $this->safe()->except(['api_keys', 'monthly_budget', 'custom_input_price', 'custom_output_price']);
        $micros = fn (string $key): ?int => $this->validated($key) === null ? null : (int) round(1_000_000 * (float) $this->validated($key));
        $list = fn (string $key): array => array_values(array_unique(array_filter(array_map('trim', $this->validated($key) ?? []))));
        $times = $list('publish_times');
        sort($times);
        $days = array_map('intval', $this->validated('week_days') ?? []);
        sort($days);
        $current = BlogAutomationSettings::current();

        return [
            ...$data, 'monthly_budget_micros' => $micros('monthly_budget'), 'custom_input_price' => $micros('custom_input_price'), 'custom_output_price' => $micros('custom_output_price'),
            'target_keywords' => $list('target_keywords'), 'categories' => $list('categories'), 'topics_to_avoid' => $list('topics_to_avoid'), 'publish_times' => $times, 'week_days' => $days,
            'model' => $data['provider'] === 'openai' ? null : ($data['model'] ?? null), // the site AI brings its own model
            'image_model' => $data['image_provider'] === 'none' ? null : $data['image_model'],
            'enabled_at' => $data['enabled'] && ! $current->enabled ? now() : $current->enabled_at,
        ];
    }
}
