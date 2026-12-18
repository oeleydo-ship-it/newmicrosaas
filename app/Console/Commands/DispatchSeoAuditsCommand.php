<?php

namespace App\Console\Commands;

use App\Domain\Billing\Services\PlanFeatures;
use App\Domain\Tools\Jobs\RunSeoAudit;
use App\Domain\Tools\Models\SeoMonitor;
use Illuminate\Console\Command;

/** Queues scheduled SEO re-audits that are due (interval from the owner's plan; plans without one are skipped). */
class DispatchSeoAuditsCommand extends Command
{
    protected $signature = 'seo:dispatch {--limit=200}';

    protected $description = 'Queue due scheduled SEO audits of owners\' listings';

    public function handle(PlanFeatures $features): int
    {
        $now = now();
        $queued = 0;

        SeoMonitor::query()
            ->with('product:id,owner_id,status,website_url')
            ->where('enabled', true)
            ->where(fn ($q) => $q->whereNull('next_audit_at')->orWhere('next_audit_at', '<=', $now))
            ->limit(max(1, (int) $this->option('limit')))
            ->get()
            ->each(function (SeoMonitor $m) use ($features, $now, &$queued) {
                $product = $m->product;
                $status = $product?->status instanceof \BackedEnum ? $product->status->value : $product?->status;
                $days = $product ? $features->forProduct($product)['seo_audit_interval_days'] : null;

                if ($days === null || $status !== 'published') {
                    $m->forceFill(['next_audit_at' => $now->copy()->addDay()])->save();

                    return;
                }

                $m->forceFill(['next_audit_at' => $now->copy()->addDays($days)])->save();
                RunSeoAudit::dispatch($product->id, null, 'scheduled');
                $queued++;
            });

        $this->info("Queued {$queued} SEO audit(s).");

        return self::SUCCESS;
    }
}
