<?php

namespace App\Http\Controllers\Admin;

use App\Domain\Admin\Models\AuditLog;
use App\Domain\Content\Automation\Ai\AiGateway;
use App\Domain\Content\Automation\Ai\BudgetLedger;
use App\Domain\Content\Automation\GenerationRuns;
use App\Domain\Content\Models\BlogAiUsage;
use App\Domain\Content\Models\BlogAutomationSettings;
use App\Domain\Content\Models\BlogGenerationRun;
use App\Domain\Forum\Automation\ForumAutomation;
use App\Domain\Forum\Models\ForumAutomationSettings;
use App\Domain\Forum\Models\ForumPost;
use App\Domain\Forum\Models\ForumTopic;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** Automatic forum threads. Super Admin only (routes), because the threads carry the name of whoever switches them on. */
class ForumAutomationController extends Controller
{
    public function show(Request $request): Response
    {
        $s = ForumAutomationSettings::current()->load('author.profile');
        $blog = BlogAutomationSettings::current();
        $name = fn (?User $user): ?string => $user?->profile?->username ? 'u/'.$user->profile->username : $user?->name;

        return Inertia::render('Admin/Forum/Automation', [
            'automation' => [
                'enabled' => $s->enabled, 'author' => $name($s->author), 'me' => $name($request->user()),
                'next_post_at' => $s->next_post_at?->toIso8601String(), 'paused_reason' => $s->paused_reason, 'forum_open' => ForumAutomation::forumOpen(),
                'running' => BlogGenerationRun::query()->active()->where('kind', 'forum')->exists(), 'failure' => $this->lastFailure(),
            ],
            'settings' => ['topic_ids' => $s->categories()->pluck('id')->all(), 'guidance' => $s->guidance ?? ''] + $s->only(['threads_per_day', 'start_hour', 'end_hour', 'timezone', 'news_enabled']),
            'topics' => ForumTopic::query()->orderBy('sort_order')->orderBy('name')->get(['id', 'name', 'slug']),
            'ai' => [
                'provider' => config("blog.providers.{$blog->provider}.label"), 'is_site_ai' => $blog->provider === 'openai', 'model' => $blog->modelName(), 'key_set' => AiGateway::apiKey($blog->provider) !== '',
                'spent' => BlogAiUsage::query()->where(['month' => BudgetLedger::month($blog), 'operation' => 'forum_thread'])->where('status', '!=', 'released')->sum('cost_micros') / 1_000_000,
                'budget' => $blog->monthly_budget_micros === null ? null : $blog->monthly_budget_micros / 1_000_000,
            ],
            'threads' => ForumPost::query()->where('is_automated', true)->with('topic:id,slug')->latest('id')->limit(15)->get()
                ->map(fn (ForumPost $p) => ['id' => $p->id, 'title' => $p->title, 'slug' => $p->slug, 'topic' => $p->topic?->slug, 'comments_count' => $p->comments_count, 'score' => $p->score, 'hidden' => $p->hidden_at !== null, 'created_at' => $p->created_at?->toIso8601String()]),
            'timezones' => \DateTimeZone::listIdentifiers(),
        ]);
    }

    public function update(Request $request, ForumAutomation $automation): RedirectResponse
    {
        $data = $request->validate([
            'threads_per_day' => ['required', 'integer', 'min:1', 'max:6'],
            'start_hour' => ['required', 'integer', 'min:0', 'max:23'],
            'end_hour' => ['required', 'integer', 'gt:start_hour', 'max:24'],
            'timezone' => ['required', 'timezone:all'],
            'topic_ids' => ['required', 'array', 'min:1'],
            'topic_ids.*' => ['integer', 'distinct', 'exists:forum_topics,id'],
            'news_enabled' => ['required', 'boolean'],
            'guidance' => ['nullable', 'string', 'max:1000'],
        ], ['topic_ids.required' => 'Choose at least one category.', 'end_hour.gt' => 'The last hour must be after the first.']);

        $settings = ForumAutomationSettings::current()->fill($data);
        $changed = array_keys($settings->getDirty());
        $settings->next_post_at = $settings->enabled ? $automation->nextSlot($settings) : null;
        $settings->save();
        AuditLog::record($request->user(), 'forum.automation_settings', $settings, ['changed' => $changed]);

        return back()->with('toast', BlogAutomationController::toast('Settings saved.'));
    }

    public function toggle(Request $request, ForumAutomation $automation): RedirectResponse
    {
        $request->validate(['enabled' => ['required', 'boolean']]);
        $enabled = $request->boolean('enabled');
        if ($enabled) {
            $this->assertKey();
            $automation->enable($request->user());
        } else {
            $automation->disable();
        }
        AuditLog::record($request->user(), $enabled ? 'forum.automation_enabled' : 'forum.automation_paused', ForumAutomationSettings::current());

        return back()->with('toast', BlogAutomationController::toast($enabled ? 'Automatic threads are on. They are posted from your account.' : 'Automatic threads are off.'));
    }

    /** One thread right away, from the account of whoever presses the button. */
    public function post(Request $request, GenerationRuns $runs): RedirectResponse
    {
        $this->assertKey();
        if (! ForumAutomation::forumOpen()) {
            throw ValidationException::withMessages(['enabled' => 'The forum or new posts are switched off in the forum settings.']);
        }
        $run = $runs->startForumThread($request->user(), $request->user());

        return back()->with('toast', $run ? BlogAutomationController::toast('Writing a thread. It appears here and in the forum in a minute or two.') : BlogAutomationController::toast('A thread is already being written.', 'error'));
    }

    private function assertKey(): void
    {
        if (AiGateway::apiKey(BlogAutomationSettings::current()->provider) === '') {
            throw ValidationException::withMessages(['enabled' => 'No AI key is set. Add it in Super Admin settings first.']);
        }
    }

    /** The error of the latest finished attempt, unless a later one went well. */
    private function lastFailure(): ?string
    {
        $last = BlogGenerationRun::query()->where('kind', 'forum')->whereIn('status', ['succeeded', 'failed'])->latest('id')->first();

        return $last?->status === 'failed' ? $last->error_message : null;
    }
}
