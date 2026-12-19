<?php

namespace App\Http\Controllers;

use App\Domain\Catalog\Enums\ProductStatus;
use App\Domain\Catalog\Models\Product;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Public product images (/media/products/{id}/{file}) and custom branding logos (/media/branding/{file}).
 * SVGs are sanitized on upload and always served with sandboxed CSP + nosniff.
 */
class MediaController extends Controller
{
    public function product(int $product, string $file): StreamedResponse|HttpResponse
    {
        abort_unless(preg_match('/^(logo|screenshot)-[a-f0-9]{16}\.(webp|svg)$/', $file, $m) === 1, 404);
        abort_unless(Product::query()->whereKey($product)->where('status', ProductStatus::Published->value)->exists(), 404);

        $path = trim((string) config('submission.public_media_prefix', 'products'), '/')."/{$product}/{$file}";
        $disk = Storage::disk((string) config('screenshots.disk'));
        abort_unless($disk->exists($path), 404);

        $isSvg = strtolower($m[2]) === 'svg';

        return $disk->response($path, null, [
            'Content-Type' => $isSvg ? 'image/svg+xml' : 'image/webp',
            'Cache-Control' => 'public, max-age=86400, immutable',
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => $isSvg ? "default-src 'none'; style-src 'unsafe-inline'; sandbox" : "default-src 'none'",
        ]);
    }

    public function branding(string $file): StreamedResponse|HttpResponse
    {
        abort_unless(preg_match('/^logo-[a-f0-9]{16}\.(png|jpg|jpeg|webp|svg)$/', $file, $m) === 1, 404);

        $path = "branding/{$file}";
        $disk = Storage::disk('local');
        abort_unless($disk->exists($path), 404);

        $ext = strtolower($m[1]);
        $isSvg = $ext === 'svg';
        $mime = match ($ext) {
            'png' => 'image/png',
            'webp' => 'image/webp',
            'svg' => 'image/svg+xml',
            default => 'image/jpeg',
        };

        return $disk->response($path, null, [
            'Content-Type' => $mime,
            'Cache-Control' => 'public, max-age=86400, immutable',
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => $isSvg ? "default-src 'none'; style-src 'unsafe-inline'; sandbox" : "default-src 'none'",
        ]);
    }

    /** Images members uploaded to forum posts (raster only, re-encoded on upload). */
    public function forum(string $file): StreamedResponse|HttpResponse
    {
        abort_unless(preg_match('/^img-[a-f0-9]{16}\.(png|jpg|webp|gif)$/', $file, $m) === 1, 404);

        $path = "forum/{$file}";
        $disk = Storage::disk((string) config('screenshots.disk', 'local'));
        abort_unless($disk->exists($path), 404);

        $mime = match (strtolower($m[1])) {
            'png' => 'image/png',
            'webp' => 'image/webp',
            'gif' => 'image/gif',
            default => 'image/jpeg',
        };

        return $disk->response($path, null, [
            'Content-Type' => $mime,
            'Cache-Control' => 'public, max-age=86400, immutable',
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'none'",
        ]);
    }

    public function blog(string $file): StreamedResponse|HttpResponse
    {
        abort_unless(preg_match('/^img-[a-f0-9]{16}\.(png|jpg|jpeg|webp|gif|svg)$/', $file, $m) === 1, 404);

        $path = "blog/{$file}";
        $disk = Storage::disk((string) config('screenshots.disk', 'local'));
        abort_unless($disk->exists($path), 404);

        $ext = strtolower($m[1]);
        $isSvg = $ext === 'svg';
        $mime = match ($ext) {
            'png' => 'image/png',
            'webp' => 'image/webp',
            'gif' => 'image/gif',
            'svg' => 'image/svg+xml',
            default => 'image/jpeg',
        };

        return $disk->response($path, null, [
            'Content-Type' => $mime,
            'Cache-Control' => 'public, max-age=86400, immutable',
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => $isSvg ? "default-src 'none'; style-src 'unsafe-inline'; sandbox" : "default-src 'none'",
        ]);
    }
}
