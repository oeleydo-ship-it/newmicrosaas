<?php

namespace App\Console\Commands;

use App\Domain\Submission\HostKey;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class BackfillHosts extends Command
{
    protected $signature = 'catalog:backfill-hosts';

    protected $description = 'Recompute products.website_host and extraction_results.final_host from the stored URLs';

    public function handle(HostKey $hosts): int
    {
        $n = 0;

        // Plain query-builder updates: no model events, no search reindex, no updated_at churn.
        DB::table('products')->select(['id', 'website_url', 'website_host'])->orderBy('id')->chunkById(500, function ($rows) use ($hosts, &$n) {
            foreach ($rows as $r) {
                $host = $hosts->fromUrl($r->website_url);
                if ($host !== $r->website_host) {
                    DB::table('products')->where('id', $r->id)->update(['website_host' => $host]);
                    $n++;
                }
            }
        });

        DB::table('extraction_results')->select(['id', 'fetched_final_url', 'final_host'])->orderBy('id')->chunkById(500, function ($rows) use ($hosts, &$n) {
            foreach ($rows as $r) {
                $host = $hosts->fromUrl($r->fetched_final_url);
                if ($host !== $r->final_host) {
                    DB::table('extraction_results')->where('id', $r->id)->update(['final_host' => $host]);
                    $n++;
                }
            }
        });

        $this->info("Updated $n row(s).");

        return self::SUCCESS;
    }
}
