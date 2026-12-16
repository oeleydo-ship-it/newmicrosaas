<?php

namespace App\Http\Controllers;

use App\Domain\Catalog\Enums\ProductStatus;
use App\Domain\Catalog\Models\Product;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Public product images (/media/products/{id}/{file}). Objects sit under products/{id}/ on the private screenshots disk
 * and are streamed ONLY while the product is published, so a pending, rejected or suspended listing's images are not
 * reachable. File names are content-hashed, hence immutable and safe to cache publicly.
 */
class MediaController extends Controller
{
    public function product(int $product, string $file): StreamedResponse|HttpResponse
    {
        abort_unless(preg_match('/^(logo|screenshot)-[a-f0-9]{16}\.webp$/', $file) === 1, 404);
        abort_unless(Product::query()->whereKey($product)->where('status', ProductStatus::Published->value)->exists(), 404);

        $path = trim((string) config('submission.public_media_prefix', 'products'), '/')."/{$product}/{$file}";
        $disk = Storage::disk((string) config('screenshots.disk'));
        abort_unless($disk->exists($path), 404);

        return $disk->response($path, null, [
            'Content-Type' => 'image/webp',
            'Cache-Control' => 'public, max-age=86400, immutable',
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'none'",
        ]);
    }

    public function branding(string $file): StreamedResponse|HttpResponse
    {
        abort_unless(preg_match('/^logo-[a-f0-9]{16}\.(png|jpg|jpeg|webp)$/', $file, $m) === 1, 404);

        $path = "branding/{$file}";
        $disk = Storage::disk('local');
        abort_unless($disk->exists($path), 404);

        $mime = match (strtolower($m[1])) {
            'png' => 'image/png',
            'webp' => 'image/webp',
            default => 'image/jpeg',
        };

        return $disk->response($path, null, [
            'Content-Type' => $mime,
            'Cache-Control' => 'public, max-age=86400, immutable',
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'none'",
        ]);
    }
}
