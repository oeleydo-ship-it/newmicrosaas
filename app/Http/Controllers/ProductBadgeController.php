<?php

namespace App\Http\Controllers;

use App\Domain\Catalog\Enums\ProductStatus;
use App\Domain\Catalog\Models\Product;
use App\Domain\Catalog\Services\HomeFeed;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/**
 * Phase 3 Viral Distribution endpoints:
 * - GET /badge/{slug}.svg      -> Live embeddable "Featured on NewMicroSaaS" SVG badge with upvote count
 * - GET /og/products/{slug}.png -> Dynamic 1200x630 OpenGraph launch share card
 * - POST /products/{slug}/verify-backlink -> Verifies homepage backlink & upgrades link to dofollow
 */
class ProductBadgeController extends Controller
{
    public function svg(string $slug): Response
    {
        $product = Product::query()
            ->where('slug', $slug)
            ->where('status', ProductStatus::Published->value)
            ->firstOrFail(['id', 'name', 'slug', 'votes_count']);

        $appName = htmlspecialchars((string) config('app.name', 'NewMicroSaaS'), ENT_XML1 | ENT_QUOTES, 'UTF-8');
        $votes = number_format((int) $product->votes_count);

        $svg = <<<SVG
<svg xmlns="http://www.w3.org/2000/svg" width="250" height="54" viewBox="0 0 250 54" role="img" aria-label="Featured on {$appName} — {$votes} upvotes">
  <rect x="0.75" y="0.75" width="248.5" height="52.5" rx="10" fill="#FAF9F7" stroke="#E8E6E1" stroke-width="1.5"/>
  <rect x="10" y="11" width="32" height="32" rx="8" fill="#F15A29"/>
  <path d="M26 19l6 12H20l6-12z" fill="#FFFFFF"/>
  <text x="52" y="23" font-family="system-ui, -apple-system, Segoe UI, sans-serif" font-size="9.5" font-weight="600" fill="#6E6A63" letter-spacing="0.4">FEATURED ON</text>
  <text x="52" y="39" font-family="system-ui, -apple-system, Segoe UI, sans-serif" font-size="14" font-weight="700" fill="#18181B">{$appName}</text>
  <line x1="194" y1="10" x2="194" y2="44" stroke="#E8E6E1" stroke-width="1"/>
  <text x="222" y="23" text-anchor="middle" font-family="system-ui, -apple-system, Segoe UI, sans-serif" font-size="11" font-weight="700" fill="#F15A29">▲</text>
  <text x="222" y="39" text-anchor="middle" font-family="system-ui, -apple-system, Segoe UI, sans-serif" font-size="13" font-weight="700" fill="#18181B">{$votes}</text>
</svg>
SVG;

        return response($svg, 200, [
            'Content-Type' => 'image/svg+xml; charset=utf-8',
            'Cache-Control' => 'public, max-age=300',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function ogImage(string $slug): Response
    {
        $product = Product::query()
            ->where('slug', $slug)
            ->where('status', ProductStatus::Published->value)
            ->firstOrFail(['id', 'name', 'slug', 'tagline', 'votes_count', 'pricing_model']);

        $appName = (string) config('app.name', 'NewMicroSaaS');
        $name = Str::limit((string) $product->name, 42, '...');
        $tagline = Str::limit((string) ($product->tagline ?: 'Discover indie micro-SaaS tools'), 95, '...');
        $votes = (int) $product->votes_count;

        if (function_exists('imagecreatetruecolor')) {
            $im = imagecreatetruecolor(1200, 630);
            $bg = imagecolorallocate($im, 250, 249, 247); // #FAF9F7
            $surface = imagecolorallocate($im, 255, 255, 255);
            $border = imagecolorallocate($im, 232, 230, 225);
            $coral = imagecolorallocate($im, 241, 90, 41); // #F15A29
            $dark = imagecolorallocate($im, 24, 24, 27);
            $muted = imagecolorallocate($im, 107, 102, 95);
            $white = imagecolorallocate($im, 255, 255, 255);

            imagefilledrectangle($im, 0, 0, 1200, 630, $bg);
            imagefilledrectangle($im, 56, 56, 1144, 574, $surface);
            imagerectangle($im, 56, 56, 1144, 574, $border);
            imagefilledrectangle($im, 56, 56, 1144, 72, $coral);

            // Brand header
            imagestring($im, 5, 100, 110, strtoupper($appName).'  |  FEATURED LAUNCH', $coral);
            // Product name (scaled via built-in font cleanly)
            imagestring($im, 5, 100, 210, $name, $dark);
            // Tagline wrapped cleanly
            $wrapped = explode("\n", wordwrap($tagline, 62, "\n"));
            foreach (array_slice($wrapped, 0, 3) as $idx => $line) {
                imagestring($im, 4, 100, 270 + ($idx * 30), $line, $muted);
            }

            // Upvote pill
            imagefilledrectangle($im, 100, 420, 340, 490, $coral);
            imagestring($im, 5, 130, 445, "UPVOTES: {$votes}", $white);

            // Footer URL
            imagestring($im, 4, 100, 525, parse_url(url('/'), PHP_URL_HOST)."/products/{$product->slug}", $muted);

            ob_start();
            imagepng($im);
            $png = (string) ob_get_clean();
            imagedestroy($im);

            return response($png, 200, [
                'Content-Type' => 'image/png',
                'Cache-Control' => 'public, max-age=1800',
                'X-Content-Type-Options' => 'nosniff',
            ]);
        }

        // SVG fallback if GD isn't compiled
        $xmlName = htmlspecialchars($name, ENT_XML1 | ENT_QUOTES, 'UTF-8');
        $xmlTag = htmlspecialchars($tagline, ENT_XML1 | ENT_QUOTES, 'UTF-8');
        $svg = "<svg xmlns=\"http://www.w3.org/2000/svg\" width=\"1200\" height=\"630\" viewBox=\"0 0 1200 630\"><rect width=\"1200\" height=\"630\" fill=\"#FAF9F7\"/><rect x=\"60\" y=\"60\" width=\"1080\" height=\"510\" rx=\"20\" fill=\"#FFFFFF\" stroke=\"#E8E6E1\" stroke-width=\"3\"/><text x=\"120\" y=\"250\" font-size=\"56\" font-weight=\"700\" fill=\"#18181B\">{$xmlName}</text><text x=\"120\" y=\"320\" font-size=\"28\" fill=\"#6B665F\">{$xmlTag}</text><text x=\"120\" y=\"460\" font-size=\"32\" font-weight=\"700\" fill=\"#F15A29\">▲ {$votes} upvotes</text></svg>";

        return response($svg, 200, ['Content-Type' => 'image/svg+xml; charset=utf-8']);
    }

    public function verifyBacklink(Request $request, string $slug): RedirectResponse
    {
        $product = Product::query()->where('slug', $slug)->firstOrFail();
        $user = $request->user();
        $canVerify = $user !== null && (
            $user->hasAnyRole(['admin', 'super_admin'])
            || $product->owner_id === $user->id
            || $product->submitted_by === $user->id
        );
        abort_unless($canVerify, 403, 'Only the product founder or an admin can verify the backlink.');

        $url = trim((string) ($product->website_url ?? ''));
        if (! preg_match('#^https?://#i', $url)) {
            return back()->with('toast', ['id' => Str::random(8), 'message' => 'Product has no valid website URL to verify.', 'variant' => 'error']);
        }

        $expectedHosts = array_filter([
            strtolower((string) parse_url((string) config('app.url'), PHP_URL_HOST)),
            'newmicrosaas.com',
        ]);

        try {
            $resp = Http::timeout(10)
                ->withUserAgent('NewMicroSaaS-BacklinkVerifier/1.0')
                ->get($url);

            if (! $resp->successful()) {
                return back()->with('toast', ['id' => Str::random(8), 'message' => "Could not reach {$url} (HTTP {$resp->status()}).", 'variant' => 'error']);
            }

            $html = strtolower((string) $resp->body());
            $found = false;
            foreach ($expectedHosts as $host) {
                if ($host !== '' && str_contains($html, $host)) {
                    $found = true;
                    break;
                }
            }

            if (! $found) {
                return back()->with('toast', [
                    'id' => Str::random(8),
                    'message' => 'Backlink not detected on your homepage yet. Add the badge HTML snippet and try again.',
                    'variant' => 'error',
                ]);
            }

            $product->forceFill([
                'backlink_verified_at' => now(),
                'dofollow_enabled' => true,
                'last_verified_at' => now(),
            ])->saveQuietly();
            HomeFeed::forget();

            return back()->with('toast', [
                'id' => Str::random(8),
                'message' => 'Backlink verified! Your outbound link is now upgraded to dofollow and your Verified Member badge is active.',
                'variant' => 'success',
            ]);
        } catch (\Throwable) {
            return back()->with('toast', [
                'id' => Str::random(8),
                'message' => 'Could not connect to your website right now. Please try again shortly.',
                'variant' => 'error',
            ]);
        }
    }
}
