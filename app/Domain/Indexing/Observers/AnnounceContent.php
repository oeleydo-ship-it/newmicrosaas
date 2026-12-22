<?php

namespace App\Domain\Indexing\Observers;

use App\Domain\Discovery\Jobs\SitemapGenerator;
use App\Domain\Indexing\Services\PublicPage;
use App\Domain\Indexing\Services\SubmissionQueue;
use Illuminate\Database\Eloquent\Model;

/**
 * Watches blog posts, products and forum threads. Working from the saved record covers every way of publishing at once:
 * the admin, approved submissions, scheduled posts, the AI blog and the AI forum threads.
 */
class AnnounceContent
{
    public function __construct(private readonly SubmissionQueue $queue) {}

    public function saving(Model $model): void
    {
        if (! $model->isDirty('content_updated_at') && (! $model->exists || $model->isDirty(PublicPage::lastModifiedAttributes($model)))) {
            $model->content_updated_at = now();
        }
    }

    public function created(Model $model): void
    {
        if (PublicPage::isIndexable($model)) {
            $this->queue->announce($model, 'published');
        }
    }

    public function updated(Model $model): void
    {
        if ($model->wasChanged('content_updated_at')) {
            SitemapGenerator::markStale();
        }

        $old = (clone $model)->setRawAttributes($model->getRawOriginal());
        $was = PublicPage::isIndexable($old);
        $is = PublicPage::isIndexable($model);
        $moved = $was && $is && $old->slug !== $model->slug;

        if ($was && (! $is || $moved)) {
            $this->queue->announce($old, 'removed');
        }
        if ($is && (! $was || $moved)) {
            $this->queue->announce($model, 'published');
        } elseif ($is && $model->wasChanged(PublicPage::contentAttributes($model))) {
            $this->queue->announce($model, 'updated');
        }
    }

    public function deleted(Model $model): void
    {
        if ($model->isForceDeleting() && $model->deleted_at !== null) {
            return; // it was gone already
        }
        $old = clone $model;
        $old->deleted_at = null;
        if (PublicPage::isIndexable($old)) {
            $this->queue->announce($old, 'removed');
        }
    }
}
