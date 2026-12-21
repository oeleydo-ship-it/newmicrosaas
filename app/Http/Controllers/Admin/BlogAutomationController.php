<?php

namespace App\Http\Controllers\Admin;

use App\Domain\Admin\Models\AuditLog;
use App\Domain\Admin\Services\Settings;
use App\Domain\Content\Automation\Ai\AiGateway;
use App\Domain\Content\Automation\Ai\BudgetLedger;
use App\Domain\Content\Automation\BlogReport;
use App\Domain\Content\Automation\GenerationRuns;
use App\Domain\Content\Automation\HealthMonitor;
use App\Domain\Content\Automation\SlotPlanner;
use App\Domain\Content\Models\BlogAutomationSettings;
use App\Domain\Content\Models\BlogGenerationLog;
use App\Domain\Content\Models\BlogGenerationRun;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\BlogAutomationSettingsRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** Monitoring, run history and settings of the AI blog automation. Settings and the on/off switch are Super Admin only (routes). */
class BlogAutomationController extends Controller
{
    public function dashboard(Request $request, BlogReport $report, HealthMonitor $health): Response
    {
        $settings = BlogAutomationSettings::current();

        return Inertia::render('Admin/Blog/Automation', [
            'automation' => [
                'enabled' => $settings->enabled, 'mode' => $settings->mode, 'timezone' => $settings->timezone, 'can_manage' => $request->user()->hasAnyRole(['super_admin']),
                'last_success_at' => $settings->last_success_at?->toIso8601String(),
            ],
            'counts' => $report->counts(),
            'usage' => $report->usage($settings),
            'traffic' => $report->traffic(),
            'upcoming' => $report->upcoming(),
            'active' => $report->runs(BlogGenerationRun::query()->active()),
            'recent' => $report->runs(BlogGenerationRun::query()->whereNotIn('status', BlogGenerationRun::ACTIVE), 12),
            'average_seconds' => $report->averageSeconds(),
            'health' => $health->report(),
            'horizon_url' => $request->user()->hasAnyRole(['super_admin']) ? url(config('horizon.path')) : null,
        ]);
    }

    public function runs(Request $request, BlogReport $report): Response
    {
        $status = (string) $request->query('status', '');

        return Inertia::render('Admin/Blog/Runs', [
            'runs' => BlogGenerationRun::query()->with(['schedule.topic:id,title', 'post:id,title'])
                ->when(in_array($status, ['queued', 'running', 'succeeded', 'failed', 'cancelled'], true), fn ($q) => $q->where('status', $status))
                ->latest('id')->paginate(25)->withQueryString()->through($report->run(...)),
            'filters' => ['status' => $status],
        ]);
    }

    public function run(BlogGenerationRun $run, BlogReport $report): Response
    {
        return Inertia::render('Admin/Blog/Run', [
            'run' => $report->run($run->load(['schedule.topic:id,title', 'post:id,title'])),
            'logs' => $run->logs()->oldest('id')->limit(300)->get()->map(fn (BlogGenerationLog $l) => ['id' => $l->id, 'level' => $l->level, 'event' => $l->event, 'message' => $l->message, 'at' => $l->created_at?->toIso8601String()]),
            'calls' => \App\Domain\Content\Models\BlogAiUsage::query()->where('blog_generation_run_id', $run->id)->oldest('id')->get()
                ->map(fn ($u) => ['id' => $u->id, 'operation' => $u->operation, 'model' => $u->model, 'status' => $u->status, 'input_tokens' => $u->input_tokens, 'output_tokens' => $u->output_tokens, 'cost' => $u->price_known ? $u->cost_micros / 1_000_000 : null]),
        ]);
    }

    public function settings(): Response
    {
        $s = BlogAutomationSettings::current();

        return Inertia::render('Admin/Blog/Settings', [
            'settings' => [
                ...$s->only(['enabled', 'mode', 'provider', 'image_provider', 'language', 'min_words', 'max_words', 'seo_enabled', 'trends_enabled', 'articles_per_period', 'period', 'generation_time', 'timezone',
                    'daily_article_limit', 'monthly_article_limit', 'max_concurrent', 'catch_up_enabled', 'catch_up_max_age_hours', 'catch_up_max_articles']),
                'model' => $s->model ?? '', 'image_model' => $s->image_model ?? '', 'niche' => $s->niche ?? '', 'audience' => $s->audience ?? '', 'writing_style' => $s->writing_style ?? '', 'brand_voice' => $s->brand_voice ?? '', 'trend_focus' => $s->trend_focus ?? '',
                'target_keywords' => $s->target_keywords ?? [], 'categories' => $s->categories ?? [], 'topics_to_avoid' => $s->topics_to_avoid ?? [], 'week_days' => $s->week_days ?? [], 'publish_times' => $s->publish_times ?? [],
                'custom_input_price' => self::dollars($s->custom_input_price), 'custom_output_price' => self::dollars($s->custom_output_price), 'monthly_budget' => self::dollars($s->monthly_budget_micros),
            ],
            // Only whether a key exists ever leaves the server.
            'providers' => collect(config('blog.providers'))->map(fn (array $p, string $id) => [
                'id' => $id, 'label' => $p['label'], 'key_set' => AiGateway::apiKey($id) !== '',
                'default_model' => $id === 'openai' ? BlogAutomationSettings::siteModel() : $p['default_model'],
                'models' => collect($id === 'openai' ? $p['models'] + config('ai.pricing') : $p['models'])->map(fn ($m, $name) => ['name' => $name, 'input' => $m['input'] / 1_000_000, 'output' => $m['output'] / 1_000_000])->values(),
                'image_models' => array_keys($p['image_models']),
            ])->values(),
            'timezones' => \DateTimeZone::listIdentifiers(),
            'trends' => ['focus' => config('blog.trends.focus'), 'outlets' => array_keys(config('blog.trends.feeds'))],
        ]);
    }

    public function updateSettings(BlogAutomationSettingsRequest $request, Settings $platform, SlotPlanner $planner): RedirectResponse
    {
        foreach ($request->validated('api_keys') ?? [] as $provider => $key) {
            if (is_string($key) && trim($key) !== '' && config("blog.providers.{$provider}")) {
                $platform->set(config("blog.providers.{$provider}.setting"), trim($key), secret: true);
            }
        }
        $settings = DB::transaction(function () use ($request, $planner) {
            $settings = BlogAutomationSettings::locked();
            $settings->fill($request->settings());
            if ($settings->enabled) {
                $this->assertReady($settings);
            }
            $changed = array_keys($settings->getDirty());
            $settings->updated_by = $request->user()->id;
            $settings->save();
            $planner->resync($settings);
            AuditLog::record($request->user(), 'blog.automation_settings', $settings, ['changed' => $changed]);

            return $settings;
        });

        return back()->with('toast', self::toast($settings->enabled ? 'Settings saved. The calendar was updated.' : 'Settings saved.'));
    }

    /** The one switch: on means it keeps going by itself. */
    public function toggle(Request $request, SlotPlanner $planner): RedirectResponse
    {
        $enabled = $request->validate(['enabled' => ['required', 'boolean']])['enabled'];
        DB::transaction(function () use ($request, $enabled, $planner) {
            $settings = BlogAutomationSettings::locked();
            $settings->enabled = $enabled;
            if ($enabled) {
                $this->assertReady($settings);
                $settings->enabled_at = now();
            }
            $settings->save();
            $planner->resync($settings);
            AuditLog::record($request->user(), $enabled ? 'blog.automation_enabled' : 'blog.automation_paused', $settings);
        });

        return back()->with('toast', self::toast($enabled ? 'Automation is on. It now runs on the server by itself.' : 'Automation is paused. Articles already scheduled are still published.'));
    }

    private function assertReady(BlogAutomationSettings $settings): void
    {
        $label = config("blog.providers.{$settings->provider}.label");
        if (AiGateway::apiKey($settings->provider) === '') {
            throw ValidationException::withMessages(['enabled' => "Add an API key for {$label} before switching automation on."]);
        }
        if ($settings->monthly_budget_micros !== null && BudgetLedger::textPrice($settings, $settings->provider, $settings->modelName()) === null) {
            throw ValidationException::withMessages(['custom_input_price' => "Enter the price of \"{$settings->modelName()}\"; without it the budget cannot be enforced."]);
        }
    }

    public function discover(Request $request, GenerationRuns $runs): RedirectResponse
    {
        $run = $runs->startDiscovery($request->user());

        return back()->with('toast', $run ? self::toast('Looking for new topics. They appear in the backlog in a minute or two.') : self::toast(
            AiGateway::apiKey(BlogAutomationSettings::current()->provider) === '' ? 'No API key is set for the AI provider.' : 'A topic search is already running.', 'error'));
    }

    private static function dollars(?int $micros): ?float
    {
        return $micros === null ? null : $micros / 1_000_000;
    }

    /** @return array{id: string, message: string, variant: string} */
    public static function toast(string $message, string $variant = 'success'): array
    {
        return ['id' => Str::random(8), 'message' => $message, 'variant' => $variant];
    }
}
