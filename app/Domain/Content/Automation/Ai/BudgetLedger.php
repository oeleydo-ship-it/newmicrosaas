<?php

namespace App\Domain\Content\Automation\Ai;

use App\Domain\Admin\Models\AiUsageLog;
use App\Domain\Content\Models\BlogAiUsage;
use App\Domain\Content\Models\BlogAutomationSettings;
use App\Domain\Content\Models\BlogGenerationRun;
use Illuminate\Support\Facades\DB;

/**
 * Keeps the monthly AI budget. Every call first reserves the most it can cost while holding the settings row lock, so
 * parallel workers cannot overspend together; afterwards the reservation is replaced by the real cost.
 */
final class BudgetLedger
{
    /** Budget months follow the automation timezone, like the calendar does. */
    public static function month(BlogAutomationSettings $settings): string
    {
        return now()->setTimezone($settings->timezone)->format('Y-m');
    }

    /** Micro-dollars used or still reserved this month. Calls whose outcome is unknown count at their maximum. */
    public static function spent(BlogAutomationSettings $settings): int
    {
        return (int) BlogAiUsage::query()->where('month', self::month($settings))->where('status', '!=', 'released')->sum('cost_micros');
    }

    /** @return array{input: int, output: int}|null micro-dollars per 1M tokens; null = unknown */
    public static function textPrice(BlogAutomationSettings $settings, string $provider, string $model): ?array
    {
        $price = config('blog.providers')[$provider]['models'][$model] ?? ($provider === 'openai' ? (config('ai.pricing')[$model] ?? null) : null);
        // The site model can change without this form being saved: a price typed for the old model must not replace a known one.
        if ($provider === 'openai' && is_array($price)) {
            return ['input' => (int) $price['input'], 'output' => (int) $price['output']];
        }
        if ($settings->custom_input_price !== null && $settings->custom_output_price !== null && $settings->provider === $provider && $settings->modelName() === $model) {
            return ['input' => $settings->custom_input_price, 'output' => $settings->custom_output_price];
        }

        return is_array($price) ? ['input' => (int) $price['input'], 'output' => (int) $price['output']] : null;
    }

    public function reserve(BlogGenerationRun $run, string $provider, string $model, string $operation, ?int $maxCost): BlogAiUsage
    {
        return DB::transaction(function () use ($run, $provider, $model, $operation, $maxCost) {
            $settings = BlogAutomationSettings::locked();
            if ($settings->monthly_budget_micros !== null) {
                if ($maxCost === null) {
                    throw AiException::permanent('price_unknown', "There is no price for the model \"{$model}\", so the monthly budget cannot be enforced. Enter its price in the AI settings.");
                }
                if (self::spent($settings) + $maxCost > $settings->monthly_budget_micros) {
                    throw AiException::permanent('budget', 'The monthly AI budget is used up. Generation continues next month or when the budget is raised.');
                }
            }

            return BlogAiUsage::query()->create([
                'blog_generation_run_id' => $run->id, 'blog_post_id' => $run->blog_post_id, 'month' => self::month($settings),
                'provider' => $provider, 'model' => $model, 'operation' => $operation, 'status' => 'reserved',
                'cost_micros' => $maxCost ?? 0, 'price_known' => $maxCost !== null,
            ]);
        });
    }

    public function settle(BlogAiUsage $usage, BlogGenerationRun $run, AiResponse $response, ?int $cost): void
    {
        DB::transaction(function () use ($usage, $run, $response, $cost) {
            $usage->update([
                'status' => 'settled', 'input_tokens' => $response->inputTokens, 'output_tokens' => $response->outputTokens,
                'images' => $response->images, 'cost_micros' => $cost ?? 0,
            ]);
            BlogGenerationRun::query()->whereKey($run->id)->update([
                'input_tokens' => DB::raw('input_tokens + '.$response->inputTokens), 'output_tokens' => DB::raw('output_tokens + '.$response->outputTokens),
                'cost_micros' => DB::raw('cost_micros + '.($cost ?? 0)), 'heartbeat_at' => now(),
            ]);
            // The site-wide AI totals in the admin include the blog.
            AiUsageLog::query()->create([
                'operation' => 'blog_'.$usage->operation, 'model' => $usage->model, 'input_tokens' => $response->inputTokens,
                'output_tokens' => $response->outputTokens, 'estimated_cost_micros' => $cost ?? 0,
            ]);
        });
    }

    /** The provider did not process the call, or (unknown) may have: then the maximum stays counted. */
    public function close(BlogAiUsage $usage, string $billing): void
    {
        $usage->update($billing === AiException::BILLING_UNKNOWN ? ['status' => 'unknown'] : ['status' => 'released', 'cost_micros' => 0]);
    }
}
