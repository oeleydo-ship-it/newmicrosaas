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
        'dimensions_too_large' => 'That image is too large in pixels. Use one up to 8192 pixels on each side and 40 megapixels in total.',
        'animated_gif' => "Animated images aren't supported.",
    ];

    public const MAX_GALLERY_IMAGES = 8;

    public function __construct(private readonly ImageOptimizer $optimizer) {}

    /**
     * @return array{id: ?int, path: string, url: string|null, alt: ?string}
     *
     * @throws ValidationException
     */
    public function handle(User $actor, Product $product, string $slot, UploadedFile $file): array
    {
        if ($slot === 'gallery' && $product->images()->count() >= self::MAX_GALLERY_IMAGES) {
            throw ValidationException::withMessages([
                'file' => 'You can upload up to '.self::MAX_GALLERY_IMAGES.' screenshots per product.',
            ]);
        }

        $bytes = (string) $file->get();
        $profile = $slot === 'logo' ? 'logo' : 'screenshot';
        $prefix = trim((string) config('submission.public_media_prefix', 'products'), '/');
        $fileKind = $slot === 'gallery' ? 'gallery' : $profile;

        if (\App\Support\Security\SvgSanitizer::isSvg($bytes)) {
            $cleanSvg = \App\Support\Security\SvgSanitizer::sanitize($bytes);
            if ($cleanSvg === null) {
                throw ValidationException::withMessages(['file' => "We couldn't read that SVG image. Try a different file."]);
            }
            $hash = substr(hash('sha256', $cleanSvg), 0, 16);
            $path = sprintf('%s/%d/%s-%s.svg', $prefix, $product->id, $fileKind, $hash);
            $storeBytes = $cleanSvg;
            $storeMime = 'image/svg+xml';
        } else {
            try {
                $image = $this->optimizer->optimize($bytes, $profile);
                $hash = substr($image->sha256, 0, 16);
                $path = sprintf('%s/%d/%s-%s.webp', $prefix, $product->id, $fileKind, $hash);
                $storeBytes = $image->bytes;
                $storeMime = $image->mime;
            } catch (ImageRejectedException $e) {
                $rawMime = match (true) {
                    str_starts_with($bytes, "\x89PNG\r\n\x1a\n") => ['image/png', 'png'],
                    str_starts_with($bytes, "\xFF\xD8\xFF") => ['image/jpeg', 'jpg'],
                    strlen($bytes) > 12 && str_starts_with($bytes, 'RIFF') && substr($bytes, 8, 4) === 'WEBP' => ['image/webp', 'webp'],
                    default => null,
                };
                if ($rawMime === null) {
                    throw ValidationException::withMessages([
                        'file' => self::MESSAGES[$e->reason] ?? "We couldn't read that image. Try a different file.",
                    ]);
                }
                [$storeMime, $ext] = $rawMime;
                $hash = substr(hash('sha256', $bytes), 0, 16);
                $path = sprintf('%s/%d/%s-%s.%s', $prefix, $product->id, $fileKind, $hash, $ext);
                $storeBytes = $bytes;
            }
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

        $createdImage = null;
        DB::transaction(function () use ($product, $slot, $path, &$createdImage) {
            if ($slot === 'logo') {
                $product->forceFill(['logo_path' => $path])->save();
            } elseif ($slot === 'gallery') {
                $nextOrder = ((int) $product->images()->max('sort_order')) + 1;
                $createdImage = ProductImage::create([
                    'product_id' => $product->id,
                    'path' => $path,
                    'alt' => "{$product->name} screenshot",
                    'sort_order' => $nextOrder,
                ]);
            } else {
                $primary = $product->images()->orderBy('sort_order')->orderBy('id')->first();
                if ($primary !== null) {
                    $primary->forceFill([
                        'path' => $path,
                        'alt' => "{$product->name} screenshot",
                    ])->save();
                    $createdImage = $primary;
                } else {
                    $createdImage = ProductImage::create([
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
            'id' => $createdImage?->id,
            'path' => $path,
            'url' => $url ? $url.'?v='.time() : null,
            'alt' => $createdImage?->alt,
        ];
    }

    public function deleteImage(User $actor, Product $product, ProductImage $image): void
    {
        if ($image->product_id !== $product->id) {
            abort(404);
        }

        $path = $image->path;
        $image->delete();

        if (is_string($path) && $path !== '' && ! ProductImage::query()->where('path', $path)->exists()) {
            try {
                Storage::disk((string) config('screenshots.disk'))->delete($path);
            } catch (Throwable) {
                // Non-fatal storage cleanup
            }
        }

        HomeFeed::forget();
        AuditLog::record($actor, 'product.screenshot_deleted', $product, ['path' => $path]);
    }
}
