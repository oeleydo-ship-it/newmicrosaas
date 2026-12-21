<?php

namespace App\Domain\Content\Models;

use App\Domain\Admin\Services\Settings;
use Illuminate\Database\Eloquent\Model;

/** The single row of automation settings. API keys are not here: they stay encrypted in platform_settings. */
class BlogAutomationSettings extends Model
{
    /** An editor approves every article. */
    public const MANUAL = 'manual';

    /** Articles that pass validation are published as soon as they are ready. */
    public const IMMEDIATE = 'immediate';

    /** Articles that pass validation are published at the configured times. */
    public const SCHEDULED = 'scheduled';

    public const MODES = [self::MANUAL, self::IMMEDIATE, self::SCHEDULED];

    protected $table = 'blog_automation_settings';

    protected $guarded = ['id', 'singleton'];

    protected function casts(): array
    {
        return [
            'enabled' => 'boolean', 'seo_enabled' => 'boolean', 'catch_up_enabled' => 'boolean', 'trends_enabled' => 'boolean',
            'target_keywords' => 'array', 'categories' => 'array', 'topics_to_avoid' => 'array', 'week_days' => 'array', 'publish_times' => 'array',
            'min_words' => 'integer', 'max_words' => 'integer', 'articles_per_period' => 'integer', 'monthly_budget_micros' => 'integer',
            'custom_input_price' => 'integer', 'custom_output_price' => 'integer', 'daily_article_limit' => 'integer', 'monthly_article_limit' => 'integer',
            'max_concurrent' => 'integer', 'catch_up_max_age_hours' => 'integer', 'catch_up_max_articles' => 'integer',
            'enabled_at' => 'datetime', 'last_tick_at' => 'datetime', 'last_success_at' => 'datetime', 'last_discovery_at' => 'datetime',
        ];
    }

    public static function current(): self
    {
        return static::query()->first() ?? static::query()->firstOrCreate(['singleton' => true], ['publish_times' => ['09:00'], 'week_days' => [1, 3, 5]])->refresh();
    }

    /** The row lock every "may this start / may this be spent" decision takes. Call inside a transaction. */
    public static function locked(): self
    {
        static::current();

        return static::query()->lockForUpdate()->firstOrFail();
    }

    public function trendFocus(): string
    {
        return $this->trend_focus ?: (string) config('blog.trends.focus');
    }

    /**
     * The model a Super Admin chose for the whole site. Read at call time, together with its key and address, so that
     * the three always belong to the same service.
     */
    public static function siteModel(): string
    {
        $stored = app(Settings::class)->get('ai_model');

        return trim(is_string($stored) && trim($stored) !== '' ? $stored : (string) config('ai.model'));
    }

    /** The site AI has no model setting of its own here; only a separate provider has. */
    public function modelName(): string
    {
        if ($this->provider === 'openai') {
            return self::siteModel();
        }

        return $this->model ?: (string) config("blog.providers.{$this->provider}.default_model");
    }
}
