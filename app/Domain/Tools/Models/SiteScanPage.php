<?php

namespace App\Domain\Tools\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['site_scan_id', 'url', 'url_hash', 'source', 'status', 'status_code', 'score', 'in_sitemap', 'rendered', 'report', 'links', 'error'])]
class SiteScanPage extends Model
{
    public const PENDING = 'pending';

    public const DONE = 'done';

    public const ERROR = 'error';

    public const SKIPPED = 'skipped';

    protected function casts(): array
    {
        return ['report' => 'array', 'links' => 'array', 'in_sitemap' => 'boolean', 'rendered' => 'boolean'];
    }

    public function scan(): BelongsTo
    {
        return $this->belongsTo(SiteScan::class, 'site_scan_id');
    }
}
