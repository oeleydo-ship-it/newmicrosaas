<?php

namespace App\Domain\Indexing\Services;

use App\Domain\Indexing\Jobs\SendSearchSubmissions;
use App\Domain\Indexing\Models\SearchSubmission;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Notes down which pages to announce. Nothing is sent here: SendSearchSubmissions, started every minute by the
 * scheduler, sends whatever is due, so that changes made close together travel in one request.
 */
class SubmissionQueue
{
    /**
     * Called while content is being saved. Runs once the change is committed (never for a rolled back one), and no
     * problem in here may reach the person who is publishing.
     */
    public function announce(Model $model, string $event): void
    {
        if (! IndexingSettings::externalAllowed()) {
            return;
        }
        $type = PublicPage::type($model);
        $url = PublicPage::url($model);
        $id = $model->getKey();

        DB::afterCommit(function () use ($type, $url, $id, $event) {
            try {
                $settings = app(IndexingSettings::class);
                if (! $settings->automatic($type)) {
                    return;
                }
                if ($settings->engineReady(SearchSubmission::INDEXNOW)) {
                    $this->add($url, $event, $type, $id);
                }
                if ($settings->engineReady(SearchSubmission::GOOGLE)) {
                    $this->addSitemap($event);
                }
            } catch (\Throwable $e) {
                report($e);
            }
        });
    }

    private function add(string $url, string $event, string $type, int $id): void
    {
        DB::transaction(function () use ($url, $event, $type, $id) {
            $waiting = SearchSubmission::query()->pending()->where(['engine' => SearchSubmission::INDEXNOW, 'url' => $url])->lockForUpdate()->first();
            if ($waiting === null) {
                $last = SearchSubmission::query()->where(['engine' => SearchSubmission::INDEXNOW, 'url' => $url, 'status' => 'submitted'])->max('submitted_at');
                $this->insert(SearchSubmission::INDEXNOW, $url, $event, $type, $id, self::notBefore($last, (int) config('indexing.indexnow.cooldown_minutes')));
            } elseif ($event === 'removed' && $waiting->event === 'published') {
                $waiting->update(['status' => 'skipped', 'message' => 'Taken offline again before it was sent.']);
            } elseif ($waiting->event === 'removed' && $event === 'published') {
                $waiting->update(['event' => 'updated', 'content_id' => $id]); // the search engine still knows the page
            } elseif ($event === 'removed') {
                $waiting->update(['event' => 'removed']);
            }
        });
    }

    private function addSitemap(string $event): void
    {
        $last = SearchSubmission::query()->where(['engine' => SearchSubmission::GOOGLE, 'status' => 'submitted'])->max('submitted_at');
        $this->insert(SearchSubmission::GOOGLE, IndexingSettings::sitemapUrl(), $event, null, null, self::notBefore($last, (int) config('indexing.google.interval_minutes')));
    }

    /** Does nothing when the page is waiting already (unique index on pending rows). */
    private function insert(string $engine, string $url, string $event, ?string $type, ?int $id, CarbonInterface $at): void
    {
        SearchSubmission::query()->insertOrIgnore([
            'engine' => $engine, 'url' => $url, 'event' => $event, 'content_type' => $type, 'content_id' => $id,
            'status' => 'pending', 'next_attempt_at' => $at, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private static function notBefore(?string $last, int $minutes): CarbonInterface
    {
        return $last === null ? now() : now()->max(Carbon::parse($last)->addMinutes($minutes));
    }

    /**
     * "Submit now": every engine that is set up, without waiting, whatever the automatic switches say.
     *
     * @param  iterable<Model>  $pages
     * @return int pages noted down for Bing
     */
    public function submitNow(iterable $pages, User $user): int
    {
        $settings = app(IndexingSettings::class);
        $rows = [];
        if ($settings->engineReady(SearchSubmission::INDEXNOW)) {
            foreach ($pages as $page) {
                $rows[] = ['engine' => SearchSubmission::INDEXNOW, 'url' => PublicPage::url($page), 'content_type' => PublicPage::type($page), 'content_id' => $page->getKey()];
            }
        }
        $count = count($rows);
        if ($settings->engineReady(SearchSubmission::GOOGLE)) {
            $rows[] = ['engine' => SearchSubmission::GOOGLE, 'url' => IndexingSettings::sitemapUrl(), 'content_type' => null, 'content_id' => null];
        }

        DB::transaction(function () use ($rows, $user) {
            $now = ['event' => 'manual', 'requested_by' => $user->id, 'attempts' => 0, 'next_attempt_at' => now(), 'updated_at' => now()];
            foreach (array_chunk($rows, 500) as $chunk) {
                foreach (collect($chunk)->groupBy('engine') as $engine => $group) {
                    SearchSubmission::query()->pending()->where('engine', $engine)->whereIn('url', $group->pluck('url'))->update($now);
                }
                SearchSubmission::query()->insertOrIgnore(array_map(fn (array $row) => $row + $now + ['status' => 'pending', 'created_at' => now()], $chunk));
            }
        });
        if ($rows !== []) {
            SendSearchSubmissions::dispatch()->afterCommit();
        }

        return $count;
    }
}
