<?php

namespace App\Domain\Content\Automation;

use App\Domain\Content\Enums\BlogScheduleStatus;
use App\Domain\Content\Models\BlogAutomationSettings;
use App\Domain\Content\Models\BlogGenerationSchedule;
use App\Domain\Content\Models\BlogPost;
use Carbon\CarbonImmutable;

/** Turns the settings into calendar entries, in the timezone the admin chose (daylight saving included). */
class SlotPlanner
{
    /** Fill the calendar ahead. Every slot has a unique key, so running this again changes nothing. */
    public function plan(BlogAutomationSettings $settings): int
    {
        $created = 0;
        $today = CarbonImmutable::now($settings->timezone)->startOfDay();
        for ($i = 0; $i <= (int) config('blog.engine.plan_days'); $i++) {
            foreach ($this->slotsOn($settings, $today->addDays($i)) as $slot) {
                // Only the future is planned: switching automation on does not fill in the past.
                if ($slot['generate_at']->isFuture()) {
                    $created += BlogGenerationSchedule::query()->insertOrIgnore([
                        ...$slot, 'generate_at' => $slot['generate_at']->utc(), 'publish_at' => $slot['publish_at']->utc(),
                        'origin' => 'auto', 'status' => BlogScheduleStatus::Planned->value, 'timezone' => $settings->timezone, 'created_at' => now(), 'updated_at' => now(),
                    ]);
                }
            }
        }

        return $created;
    }

    /** After a settings change: replace upcoming automatic slots nobody edited. Everything else stays. */
    public function resync(BlogAutomationSettings $settings): void
    {
        BlogGenerationSchedule::query()->where(['origin' => 'auto', 'status' => BlogScheduleStatus::Planned->value, 'is_customized' => false, 'runs_count' => 0])
            ->whereNull('blog_topic_id')->where('generate_at', '>', now())->delete();
        if ($settings->enabled) {
            $this->plan($settings);
        }
    }

    /** @return list<array{slot_key: string, generate_at: CarbonImmutable, publish_at: CarbonImmutable}> */
    private function slotsOn(BlogAutomationSettings $settings, CarbonImmutable $day): array
    {
        $times = $this->times($settings);
        $slots = [];
        for ($n = 1; $n <= $this->articlesOn($settings, $day); $n++) {
            $generate = $day->setTimeFromTimeString($settings->generation_time);
            $publish = $day->setTimeFromTimeString($times[($n - 1) % count($times)]);
            $slots[] = [
                'slot_key' => 'auto:'.$day->toDateString().':'.$n, 'generate_at' => $generate,
                'publish_at' => $publish->greaterThan($generate) ? $publish : $publish->addDay()->setTimeFromTimeString($times[($n - 1) % count($times)]),
            ];
        }

        return $slots;
    }

    private function articlesOn(BlogAutomationSettings $settings, CarbonImmutable $day): int
    {
        if ($settings->period !== 'week') {
            return $settings->articles_per_period;
        }
        // n articles a week, dealt out over the chosen weekdays in order.
        $days = array_values(array_unique(array_map('intval', $settings->week_days ?: [1])));
        sort($days);
        $position = array_search($day->dayOfWeekIso, $days, true);

        return $position === false ? 0 : intdiv($settings->articles_per_period, count($days)) + ($position < $settings->articles_per_period % count($days) ? 1 : 0);
    }

    /** @return non-empty-list<string> */
    private function times(BlogAutomationSettings $settings): array
    {
        $times = array_values(array_unique($settings->publish_times ?: ['09:00']));
        sort($times);

        return $times;
    }

    /** The next configured publication time nothing else has taken. */
    public function nextPublishTime(BlogAutomationSettings $settings): CarbonImmutable
    {
        $day = CarbonImmutable::now($settings->timezone)->startOfDay();
        for ($i = 0; $i <= 90; $i++) {
            foreach ($this->times($settings) as $time) {
                $at = $day->addDays($i)->setTimeFromTimeString($time)->utc();
                if ($at->isFuture() && ! BlogPost::query()->where('status', 'scheduled')->where('published_at', $at)->exists()
                    && ! BlogGenerationSchedule::query()->whereIn('status', [BlogScheduleStatus::Planned->value, ...BlogScheduleStatus::inProgress()])->where('publish_at', $at)->exists()) {
                    return $at;
                }
            }
        }

        return CarbonImmutable::now()->addDay();
    }

    /** When a planned time has already passed: as soon as possible, but not right on top of another automated article. */
    public function afterMissedTime(?int $exceptPost = null): CarbonImmutable
    {
        $gap = (int) config('blog.engine.publish_gap_minutes');
        $at = CarbonImmutable::now();
        for ($i = 0; $i < 100; $i++) {
            $near = BlogPost::query()->whereNotNull('generation_schedule_id')->when($exceptPost, fn ($q) => $q->whereKeyNot($exceptPost))->whereIn('status', ['scheduled', 'published'])
                ->where('published_at', '>', $at->subMinutes($gap))->where('published_at', '<', $at->addMinutes($gap))->max('published_at');
            if ($near === null) {
                break;
            }
            $at = CarbonImmutable::parse($near, 'UTC')->addMinutes($gap);
        }

        return $at;
    }
}
