<?php

namespace App\Domain\Tools\Services;

use App\Domain\Catalog\Models\Product;
use App\Domain\Community\Services\Notifier;
use App\Domain\Tools\Events\SeoAuditCompleted;
use App\Domain\Tools\Models\SeoAudit;
use App\Domain\Tools\Models\SeoMonitor;
use App\Models\User;
use App\Notifications\SeoScoreDropped;
use App\Support\Security\FetchFailedException;
use App\Support\Security\UnsafeUrlException;

/**
 * Audits a listing's own website (never an owner-supplied URL), stores the result, and tells the owner when a
 * scheduled audit finds the score dropped by 10 points or more.
 */
class SeoAuditRunner
{
    public const DROP_ALERT_POINTS = 10;

    public function __construct(private readonly SeoAnalyzer $analyzer) {}

    public function run(Product $product, ?int $userId, string $trigger = 'manual'): SeoAudit
    {
        $url = (string) $product->website_url;
        $previous = SeoAudit::query()->where('product_id', $product->id)->whereNotNull('score')->latest('id')->value('score');

        try {
            $r = $this->analyzer->analyze($url, withPreviewImage: false);
            $audit = SeoAudit::query()->create([
                'product_id' => $product->id,
                'user_id' => $userId,
                'url' => $url,
                'score' => $r['score'],
                'summary' => $r['summary'] + ['response_ms' => $r['response_ms']],
                'checks' => $r['checks'],
                'trigger' => $trigger,
                'created_at' => now(),
            ]);
        } catch (UnsafeUrlException|FetchFailedException $e) {
            $audit = SeoAudit::query()->create([
                'product_id' => $product->id, 'user_id' => $userId, 'url' => $url,
                'error' => mb_substr($e->publicMessage(), 0, 250), 'trigger' => $trigger, 'created_at' => now(),
            ]);
        }

        if ($audit->score !== null) {
            SeoMonitor::query()->where('product_id', $product->id)->update(['last_score' => $audit->score, 'last_audited_at' => now()]);
        }

        $ownerId = $product->owner_id;
        $owner = $ownerId ? User::query()->find($ownerId) : null;
        if ($owner && $trigger === 'scheduled' && $previous !== null && $audit->score !== null && (int) $previous - $audit->score >= self::DROP_ALERT_POINTS) {
            Notifier::send($owner, new SeoScoreDropped($product->id, (string) $product->name, (int) $previous, (int) $audit->score), 'seo-drop:'.$audit->id);
        }

        foreach (array_unique(array_filter([$userId, $ownerId])) as $notify) {
            SeoAuditCompleted::dispatch((int) $notify, ['product_id' => $product->id, 'score' => $audit->score]);
        }

        return $audit;
    }
}
