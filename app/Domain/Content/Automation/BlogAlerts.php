<?php

namespace App\Domain\Content\Automation;

use App\Domain\Community\Services\NotificationPreferences;
use App\Domain\Community\Services\Notifier;
use App\Domain\Content\Automation\Ai\BudgetLedger;
use App\Domain\Content\Models\BlogAutomationSettings;
use App\Domain\Content\Models\BlogGenerationLog;
use App\Domain\Content\Models\BlogGenerationRun;
use App\Domain\Identity\Models\Role;
use App\Models\User;
use App\Notifications\BlogAutomationAlert;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/** One message per incident to every Super Admin, in the app and by email. */
class BlogAlerts
{
    private const DOWN_SINCE = 'blog:workers-down-since';

    public function __construct(private readonly WorkerProbe $workers) {}

    public function check(BlogAutomationSettings $settings): void
    {
        $this->workers($settings);
        if (! $settings->enabled) {
            return;
        }
        $failures = HealthMonitor::failuresInARow();
        if ($failures >= (int) config('blog.engine.failure_alert_threshold')) {
            $error = BlogGenerationRun::query()->where(['kind' => 'article', 'status' => 'failed'])->latest('id')->value('error_message');
            $this->send('failures:'.HealthMonitor::lastSuccessId(), 'generation keeps failing', "{$failures} article runs in a row have failed. Latest reason: {$error}");
        }
        $budget = $settings->monthly_budget_micros;
        if ($budget !== null) {
            $month = BudgetLedger::month($settings);
            $stopped = BlogGenerationRun::query()->where('error_code', 'budget')->where('finished_at', '>=', now($settings->timezone)->startOfMonth()->utc())->exists();
            if ($stopped || BudgetLedger::spent($settings) >= $budget) {
                $this->send("budget:{$month}:{$budget}", 'monthly budget reached', 'The AI budget of $'.number_format($budget / 1_000_000, 2)." for {$month} is used up. No new articles are written until next month or until you raise it. Approved articles are still published.");
            }
        }
    }

    private function workers(BlogAutomationSettings $settings): void
    {
        $probe = $this->workers->check();
        if (! in_array($probe['status'], ['stopped', 'paused'], true)) {
            Cache::forget(self::DOWN_SINCE);

            return;
        }
        $since = (int) Cache::rememberForever(self::DOWN_SINCE, fn () => now()->getTimestamp());
        $needed = $settings->enabled || BlogGenerationRun::query()->active()->exists();
        if ($needed && now()->getTimestamp() - $since >= 60 * (int) config('blog.engine.worker_alert_minutes')) {
            $this->send("workers:{$since}", 'queue workers '.$probe['status'], 'No running worker for: '.implode(', ', $probe['missing']).'. Check that Horizon is running on the server. Work continues by itself once it is.');
        }
    }

    private function send(string $incident, string $title, string $text): void
    {
        $alert = new BlogAutomationAlert($title, $text);
        $sent = false;
        foreach (User::query()->whereHas('roles', fn ($q) => $q->where('slug', Role::SUPER_ADMIN))->get() as $user) {
            $claimed = DB::transaction(function () use ($user, $alert, $incident) {
                if (! Notifier::claim($user, BlogAutomationAlert::type(), $incident)) {
                    return false;
                }
                $user->notifyNow($alert, ['database']);

                return true;
            });
            $sent = $sent || $claimed;
            if ($claimed && NotificationPreferences::mailAllowed($user, BlogAutomationAlert::type())) {
                rescue(fn () => $user->notifyNow($alert, ['mail'])); // a broken mail server must not stop the tick
            }
        }
        if ($sent) {
            BlogGenerationLog::write('alert', "Alert sent: {$title}. {$text}", level: 'warning');
        }
    }
}
