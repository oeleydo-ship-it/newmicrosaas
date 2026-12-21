<?php

namespace App\Domain\Forum\Automation;

use App\Domain\Admin\Services\Settings;
use App\Domain\Content\Automation\GenerationRuns;
use App\Domain\Content\Models\BlogGenerationLog;
use App\Domain\Content\Models\BlogGenerationRun;
use App\Domain\Forum\Models\ForumAutomationSettings;
use App\Models\User;
use Carbon\CarbonImmutable;

/**
 * Decides when the next automatic forum thread is due. Called every minute by the blog heartbeat (`blog:tick`).
 *
 * Threads always belong to the Super Admin who switched this on (or pressed "Post one now"), never to other members:
 * nobody gets words put in their mouth. Readers see an "AI-assisted" label.
 */
class ForumAutomation
{
    /** A slot missed by more than this (server down) is skipped instead of posted at an odd hour. */
    private const LATE_MINUTES = 120;

    public function __construct(private readonly GenerationRuns $runs) {}

    public function tick(): void
    {
        $settings = ForumAutomationSettings::current();
        if (! $settings->enabled) {
            return;
        }
        if (! self::mayPost($settings->author)) {
            $this->disable('The account that posts the threads is no longer a Super Admin. Switch this on again from another account.');

            return;
        }
        $due = $settings->next_post_at;
        if ($due !== null && $due->isFuture()) {
            return;
        }
        // Move on first: whatever happens to this thread, it can never be started twice.
        $settings->update(['next_post_at' => $this->nextSlot($settings)]);
        if ($due === null || $due->lt(now()->subMinutes(self::LATE_MINUTES))) {
            return;
        }
        if (! self::forumOpen()) {
            BlogGenerationLog::write('forum_skipped', 'No forum thread was written: the forum or new posts are switched off.', level: 'warning');

            return;
        }
        if ($this->runs->startForumThread($settings->author) === null) {
            BlogGenerationLog::write('forum_skipped', 'No forum thread was written: another one is still in progress or no AI key is set.', level: 'warning');
        }
    }

    public function enable(User $author): void
    {
        $settings = ForumAutomationSettings::current();
        $settings->fill(['enabled' => true, 'author_id' => $author->id, 'paused_reason' => null, 'next_post_at' => $this->nextSlot($settings)])->save();
    }

    public function disable(?string $reason = null): void
    {
        ForumAutomationSettings::current()->update(['enabled' => false, 'paused_reason' => $reason, 'next_post_at' => null]);
        // Off means off: a thread that is being written is not posted either, unless a person asked for it.
        BlogGenerationRun::query()->active()->where('kind', 'forum')->whereNull('requested_by')->update(['status' => 'cancelled', 'finished_at' => now(), 'updated_at' => now()]);
    }

    /** The day's threads, spread evenly over the posting hours. */
    public function nextSlot(ForumAutomationSettings $settings): CarbonImmutable
    {
        $now = CarbonImmutable::now($settings->timezone);
        $step = ($settings->end_hour - $settings->start_hour) * 60 / $settings->threads_per_day;
        for ($day = 0; ; $day++) {
            for ($i = 0; $i < $settings->threads_per_day; $i++) {
                $minute = $settings->start_hour * 60 + (int) (($i + 0.5) * $step);
                $slot = $now->startOfDay()->addDays($day)->setTime(intdiv($minute, 60), $minute % 60);
                if ($slot->gt($now)) {
                    return $slot->utc();
                }
            }
        }
    }

    public static function mayPost(?User $user): bool
    {
        return $user !== null && $user->hasRole('super_admin');
    }

    public static function forumOpen(): bool
    {
        $on = fn (string $key): bool => filter_var(app(Settings::class)->get($key, true), FILTER_VALIDATE_BOOLEAN);

        return $on('forum_enabled') && $on('forum_allow_posts');
    }
}
