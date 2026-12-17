<?php

namespace App\Domain\Submission\Jobs;

use App\Domain\Catalog\Models\ProductImage;
use App\Domain\Extraction\Models\ExtractionResult;
use App\Domain\Submission\Models\Submission;
use App\Domain\Submission\Services\SubmissionAssets;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Storage;

/**
 * After approval: copies the chosen logo and the desktop screenshot from the private submission prefix to the product's
 * public media prefix (products/{id}/..., server-side S3 copy, same private bucket). They are then served by
 * MediaController, which only answers for PUBLISHED products. Idempotent: re-running copies nothing twice.
 */
class PublishSubmissionAssets implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $backoff = 30;

    public function __construct(public readonly int $submissionId) {}

    public function handle(): void
    {
        $submission = Submission::query()->with('product')->find($this->submissionId);
        $product = $submission?->product;
        // Copy regardless of the product's current status (it may have been suspended in between): the media route only
        // serves Published products, so a copy made for a suspended product stays private until it is published again.
        if ($product === null) {
            return;
        }

        $result = ExtractionResult::query()->where('submission_id', $submission->id)->first();
        $disk = Storage::disk((string) config('screenshots.disk'));
        $prefix = trim((string) config('submission.public_media_prefix', 'products'), '/')."/{$product->id}";

        if (($logo = SubmissionAssets::slot($result, 'logo')) !== null) {
            $ext = str_ends_with(strtolower((string) $logo['path']), '.svg') ? 'svg' : 'webp';
            $dest = "{$prefix}/logo-".substr(hash('sha256', $logo['path']), 0, 16).".{$ext}";
            $this->copy($disk, $logo['path'], $dest);
            if ($product->logo_path !== $dest) {
                $product->forceFill(['logo_path' => $dest])->save();
            }
        }

        if (($shot = SubmissionAssets::slot($result, 'screenshot')) !== null) {
            $ext = pathinfo((string) $shot['path'], PATHINFO_EXTENSION) ?: 'webp';
            $dest = "{$prefix}/screenshot-".substr(hash('sha256', $shot['path']), 0, 16).".{$ext}";
            $this->copy($disk, $shot['path'], $dest);
            ProductImage::query()->firstOrCreate(
                ['product_id' => $product->id, 'path' => $dest],
                ['alt' => 'Screenshot of '.$product->name, 'sort_order' => 0],
            );
        }

        foreach (SubmissionAssets::galleryEntries($result) as $idx => $extra) {
            $ext = pathinfo((string) $extra['path'], PATHINFO_EXTENSION) ?: 'webp';
            $dest = "{$prefix}/gallery-".substr(hash('sha256', $extra['path']), 0, 16).".{$ext}";
            $this->copy($disk, $extra['path'], $dest);
            ProductImage::query()->firstOrCreate(
                ['product_id' => $product->id, 'path' => $dest],
                ['alt' => 'Screenshot '.($idx + 2).' of '.$product->name, 'sort_order' => $idx + 1],
            );
        }
    }

    private function copy($disk, string $from, string $to): void
    {
        if (! $disk->exists($to)) {
            $disk->copy($from, $to);
        }
    }
}
