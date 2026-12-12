<?php

namespace App\Console\Commands;

use App\Domain\Catalog\Models\Product;
use App\Domain\Submission\Models\Submission;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Makes the Playwright workflow-A spec re-runnable: removes the products and submissions that point at the e2e
 * fixture host. Refuses to run outside local/testing and only ever touches rows for hosts in E2E_ALLOW_HOSTS.
 */
class E2eReset extends Command
{
    protected $signature = 'e2e:reset';

    protected $description = 'Remove products/submissions for the e2e fixture host(s) (local/testing only)';

    public function handle(): int
    {
        if (! app()->environment(['local', 'testing'])) {
            $this->error('e2e:reset only runs in the local or testing environment.');

            return self::FAILURE;
        }
        $hosts = (array) config('security.fetch_allow_hosts', []);
        if ($hosts === []) {
            $this->error('E2E_ALLOW_HOSTS is empty; nothing to reset.');

            return self::FAILURE;
        }

        $removed = DB::transaction(function () use ($hosts) {
            // submissions.domain is the registrable domain (example.com), so match on the normalized URL's host instead.
            $urlMatch = fn ($q) => $q->where(function ($w) use ($hosts) {
                foreach ($hosts as $h) {
                    $e = addcslashes($h, '%_\\');
                    $w->orWhere('normalized_url', 'like', "http://{$e}/%")->orWhere('normalized_url', 'like', "https://{$e}/%");
                }
            });
            $submissions = Submission::where($urlMatch)->get();
            foreach ($submissions as $s) {
                Storage::disk('s3')->deleteDirectory("submissions/{$s->id}");
            }
            $productIds = Product::withTrashed()->whereIn('website_host', $hosts)->pluck('id');
            foreach ($productIds as $id) {
                Storage::disk('s3')->deleteDirectory("products/{$id}");
            }
            $subs = Submission::where($urlMatch)->delete();
            // Products soft-delete and a soft-deleted product still reserves its host, so remove them for real.
            $prods = Product::withTrashed()->whereIn('website_host', $hosts)->forceDelete();

            return [$subs, $prods];
        });

        $this->info("Removed {$removed[0]} submission(s) and {$removed[1]} product(s) for ".implode(', ', $hosts).'.');

        return self::SUCCESS;
    }
}
