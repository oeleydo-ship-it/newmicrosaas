<?php

namespace App\Domain\Indexing\Jobs;

use App\Domain\Indexing\Models\SearchSubmission;
use App\Domain\Indexing\Services\GoogleSearchConsole;
use App\Domain\Indexing\Services\IndexingSettings;
use App\Domain\Indexing\Services\IndexNowClient;
use App\Domain\Indexing\Services\PublicPage;
use App\Domain\Indexing\Services\SubmissionFailed;
use Illuminate\Contracts\Queue\ShouldBeUniqueUntilProcessing;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Cache;

/**
 * Sends what is due. Retries are kept in the database (next_attempt_at) instead of in the queue, so that they survive a
 * restart and later changes can join a batch that is waiting for its next try.
 */
class SendSearchSubmissions implements ShouldBeUniqueUntilProcessing, ShouldQueue
{
    use Queueable;

    private const MAX_BATCHES = 10;

    public int $tries = 1;

    public int $timeout = 180;

    public int $uniqueFor = 300;

    public function handle(IndexingSettings $settings, IndexNowClient $indexNow, GoogleSearchConsole $google): void
    {
        if (! IndexingSettings::externalAllowed()) {
            return;
        }
        Cache::lock('indexing:send', $this->timeout + 10)->get(function () use ($settings, $indexNow, $google) {
            $this->send(SearchSubmission::GOOGLE, 1, $settings, fn (Collection $rows) => $google->submitSitemap($rows->first()->url));
            for ($i = 0; $i < self::MAX_BATCHES; $i++) {
                if (! $this->send(SearchSubmission::INDEXNOW, (int) config('indexing.indexnow.batch'), $settings, fn (Collection $rows) => $indexNow->submit($rows->pluck('url')->all()))) {
                    break;
                }
            }
        });
    }

    /**
     * @param  callable(Collection<int, SearchSubmission>): int  $submit  returns the HTTP status
     * @return bool whether there may be more to send now
     */
    private function send(string $engine, int $limit, IndexingSettings $settings, callable $submit): bool
    {
        $due = SearchSubmission::query()->due()->where('engine', $engine)->orderBy('next_attempt_at')->orderBy('id')->limit($limit)->get();
        if ($due->isEmpty()) {
            return false;
        }
        $rows = $this->stillWanted($engine, $due, $settings);
        if ($rows->isNotEmpty()) {
            try {
                $status = $submit($rows);
                $this->update($rows, [
                    'status' => 'submitted', 'submitted_at' => now(), 'http_status' => $status,
                    'message' => $status === 202 ? 'Received. Bing is still checking the key file.' : null,
                ]);
            } catch (\Throwable $e) {
                $this->recordFailure($rows, $e);

                return false;
            }
        }

        return $due->count() === $limit;
    }

    /**
     * Things may have changed since a row was written: switches, and above all whether the page is still public.
     *
     * @param  Collection<int, SearchSubmission>  $rows
     * @return Collection<int, SearchSubmission>
     */
    private function stillWanted(string $engine, Collection $rows, IndexingSettings $settings): Collection
    {
        if (! $settings->engineReady($engine)) {
            $this->update($rows, ['status' => 'skipped', 'message' => 'This search engine is switched off or not set up.']);

            return $rows->take(0);
        }

        $off = $rows->filter(fn (SearchSubmission $r) => $r->event !== 'manual' && ! ($r->content_type === null ? $settings->on('enabled') : $settings->automatic($r->content_type)));
        $this->update($off, ['status' => 'skipped', 'message' => 'Switched off before it was sent.']);
        $rows = $rows->diff($off);

        $pages = $rows->whereNotNull('content_type')->where('event', '!=', 'removed');
        $gone = $rows->take(0);
        foreach ($pages->groupBy('content_type') as $type => $group) {
            $public = PublicPage::TYPES[$type]::query()->whereKey($group->pluck('content_id'))->get()
                ->filter(fn ($page) => PublicPage::isIndexable($page) && $settings->reachable($type))->map(fn ($page) => PublicPage::url($page))->flip();
            $gone = $gone->concat($group->reject(fn (SearchSubmission $r) => $public->has($r->url)));
        }
        $this->update($gone, ['status' => 'skipped', 'message' => 'The page was no longer public.']);

        return $rows->diff($gone);
    }

    /** @param  Collection<int, SearchSubmission>  $rows */
    private function recordFailure(Collection $rows, \Throwable $e): void
    {
        $known = $e instanceof SubmissionFailed;
        if (! $known) {
            report($e);
        }
        $backoff = (array) config('indexing.backoff_minutes');
        $values = ['http_status' => $known ? $e->httpStatus : null, 'message' => mb_substr($known ? $e->getMessage() : 'Unexpected error; see the server log.', 0, 500)];
        foreach ($rows->groupBy('attempts') as $attempts => $group) {
            $retry = (! $known || $e->temporary) && isset($backoff[$attempts]);
            $this->update($group, $values + ['attempts' => $attempts + 1] + ($retry
                ? ['next_attempt_at' => now()->addSeconds(max((int) $backoff[$attempts] * 60, $known ? $e->retryAfter : 0))]
                : ['status' => 'failed']));
        }
    }

    /**
     * Only rows that still wait: one may have been settled while the request was under way.
     *
     * @param  Collection<int, SearchSubmission>  $rows
     * @param  array<string, mixed>  $values
     */
    private function update(Collection $rows, array $values): void
    {
        if ($rows->isNotEmpty()) {
            SearchSubmission::query()->pending()->whereKey($rows->modelKeys())->update($values);
        }
    }
}
