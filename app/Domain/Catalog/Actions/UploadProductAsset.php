<?php

namespace App\Domain\Catalog\Actions;

use App\Domain\Admin\Models\AuditLog;
use App\Domain\Catalog\Models\Product;
use App\Domain\Catalog\Models\ProductImage;
use App\Domain\Catalog\Presenters\ProductCardPresenter;
use App\Domain\Catalog\Services\HomeFeed;
use App\Domain\Extraction\Exceptions\ImageRejectedException;
use App\Domain\Extraction\Services\ImageOptimizer;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Replaces a product's icon logo or primary screenshot directly (used by Admin/Super Admin
 * product edit and Owner product edit). Re-encodes to WebP via ImageOptimizer and stores under
 * products/{id}/{logo|screenshot}-{hash16}.webp so MediaController streams it safely.
 */
class UploadProductAsset
{
    private const MESSAGES = [
        'svg_not_supported' => "SVG images aren't supported. Upload a PNG, JPEG or WebP image.",
        'unsupported_type' => 'Upload a PNG, JPEG, WebP or GIF image.',
        'too_large' => 'That image file is too large.',
        'dimensions_too_large' => 'That image is too large in pixels. Use one up to 4096 x 4096.',
        'animated_gif' => "Animated images aren't supported.",
    ];

    public function __construct(private readonly ImageOptimizer $optimizer) {}

    /**
     * @return array{path: string, url: string|null}
     *
     * @throws ValidationException
     */
    public function handle(User $actor, Product $product, string $slot, UploadedFile $file): array
    {
        $bytes = (string) $file->get();
        $profile = $slot === 'logo' ? 'logo' : 'screenshot';
        $prefix = trim((string) config('submission.public_media_prefix', 'products'), '/');

        if (\App\Support\Security\SvgSanitizer::isSvg($bytes)) {
            $cleanSvg = \App\Support\Security\SvgSanitizer::sanitize($bytes);
            if ($cleanSvg === null) {
                throw ValidationException::withMessages(['file' => "We couldn't read that SVG image. Try a different file."]);
            }
            $hash = substr(hash('sha256', $cleanSvg), 0, 16);
            $path = sprintf('%s/%d/%s-%s.svg', $prefix, $product->id, $profile, $hash);
            $storeBytes = $cleanSvg;
            $storeMime = 'image/svg+xml';
        } else {
            try {
                $image = $this->optimizer->optimize($bytes, $profile);
            } catch (ImageRejectedException $e) {
                throw ValidationException::withMessages([
                    'file' => self::MESSAGES[$e->reason] ?? "We couldn't read that image. Try a different file.",
                ]);
            }

            $hash = substr($image->sha256, 0, 16);
            $path = sprintf('%s/%d/%s-%s.webp', $prefix, $product->id, $profile, $hash);
            $storeBytes = $image->bytes;
            $storeMime = $image->mime;
        }

        $disk = Storage::disk((string) config('screenshots.disk'));
        try {
            $ok = $disk->put($path, $storeBytes, ['visibility' => 'private', 'mimetype' => $storeMime]);
        } catch (Throwable $e) {
            Log::error('Product asset upload storage error.', [
                'product_id' => $product->id,
                'slot' => $slot,
                'error' => $e->getMessage(),
            ]);
            throw ValidationException::withMessages(['file' => "We couldn't store that image right now. Please try again."]);
        }

        if ($ok === false) {
            throw ValidationException::withMessages(['file' => "We couldn't store that image right now. Please try again."]);
        }

        DB::transaction(function () use ($product, $slot, $path) {
            if ($slot === 'logo') {
                $product->forceFill(['logo_path' => $path])->save();
            } else {
                $primary = $product->images()->orderBy('sort_order')->orderBy('id')->first();
                if ($primary !== null) {
                    $primary->forceFill([
                        'path' => $path,
                        'alt' => "{$product->name} screenshot",
                    ])->save();
                } else {
                    ProductImage::create([
                        'product_id' => $product->id,
                        'path' => $path,
                        'alt' => "{$product->name} screenshot",
                        'sort_order' => 0,
                    ]);
                }
            }
        });

        HomeFeed::forget();
        AuditLog::record($actor, "product.{$slot}_updated", $product, ['path' => $path]);

        $url = ProductCardPresenter::logoUrl($path);

        return [
            'path' => $path,
            'url' => $url ? $url.'?v='.time() : null,
        ];
    }
}
