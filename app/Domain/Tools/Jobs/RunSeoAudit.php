<?php

namespace App\Domain\Tools\Jobs;

use App\Domain\Catalog\Models\Product;
use App\Domain\Tools\Services\SeoAuditRunner;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

final class RunSeoAudit implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 1;

    public int $timeout = 60;

    public int $uniqueFor = 120;

    public function __construct(public readonly int $productId, public readonly ?int $userId, public readonly string $trigger = 'manual') {}

    public function uniqueId(): string
    {
        return (string) $this->productId;
    }

    public function handle(SeoAuditRunner $runner): void
    {
        $product = Product::query()->find($this->productId);
        if ($product !== null && $product->website_url) {
            $runner->run($product, $this->userId, $this->trigger);
        }
    }
}
