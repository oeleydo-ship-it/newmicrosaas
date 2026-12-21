<?php

namespace App\Domain\Content\Automation;

use App\Domain\Content\Automation\Ai\AiGateway;
use App\Domain\Content\Automation\Ai\BudgetLedger;
use App\Domain\Content\Models\BlogAutomationSettings;
use App\Domain\Content\Models\BlogGenerationRun;

/** Is the unattended machinery alive? Used by the dashboard, `blog:health` and the alerts. */
class HealthMonitor
{
    public function __construct(private readonly WorkerProbe $workers) {}

    /**
     * @return array{ok: bool, scheduler: string, last_tick_at: ?string, workers: string, missing_queues: list<string>, queue_sizes: array<string, ?int>, problems: list<string>}
     */
    public function report(): array
    {
        $settings = BlogAutomationSettings::current();
        $probe = $this->workers->check();
        $scheduler = match (true) {
            $settings->last_tick_at === null => 'never',
            $settings->last_tick_at->lt(now()->subMinutes(5)) => 'stopped',
            default => 'running',
        };
        $problems = [];
        if ($scheduler !== 'running') {
            $problems[] = $scheduler === 'never' ? 'The scheduler has not run yet.' : 'The scheduler has stopped.';
        }
        if (in_array($probe['status'], ['stopped', 'paused'], true)) {
            $problems[] = 'Queue workers are '.$probe['status'].': '.implode(', ', $probe['missing']).'.';
        }
        if ($settings->enabled) {
            if (AiGateway::apiKey($settings->provider) === '') {
                $problems[] = 'No API key is set for the chosen AI provider.';
            }
            if ($settings->monthly_budget_micros !== null && BudgetLedger::spent($settings) >= $settings->monthly_budget_micros) {
                $problems[] = 'The monthly AI budget is used up.';
            }
            $failures = self::failuresInARow();
            if ($failures >= (int) config('blog.engine.failure_alert_threshold')) {
                $problems[] = "The last {$failures} generation runs failed.";
            }
        }

        return [
            'ok' => $problems === [], 'scheduler' => $scheduler, 'last_tick_at' => $settings->last_tick_at?->toIso8601String(),
            'workers' => $probe['status'], 'missing_queues' => $probe['missing'], 'queue_sizes' => $this->workers->sizes(), 'problems' => $problems,
        ];
    }

    public static function failuresInARow(): int
    {
        return BlogGenerationRun::query()->where(['kind' => 'article', 'status' => 'failed'])->where('id', '>', self::lastSuccessId())->count();
    }

    public static function lastSuccessId(): int
    {
        return (int) BlogGenerationRun::query()->where(['kind' => 'article', 'status' => 'succeeded'])->max('id');
    }
}
