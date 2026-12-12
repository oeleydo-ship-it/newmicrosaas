<?php

namespace App\Console\Commands;

use App\Domain\Extraction\Schema\ListingLimitsExporter;
use Illuminate\Console\Command;

class ExportListingLimits extends Command
{
    protected $signature = 'listing:export-limits';

    protected $description = 'Write the listing field limits shared with the React preview form (resources/js/lib/listingLimits.ts)';

    public function handle(): int
    {
        file_put_contents(base_path(ListingLimitsExporter::PATH), ListingLimitsExporter::render());
        $this->info('Wrote '.ListingLimitsExporter::PATH);

        return self::SUCCESS;
    }
}
