<?php

namespace App\Http\Controllers;

use App\Domain\Billing\Services\PlanFeatures;
use App\Domain\Catalog\Enums\ProductStatus;
use App\Domain\Catalog\Models\Product;
use App\Domain\Monitoring\Models\UptimeMonitor;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * GET /widgets/{slug}.js: the embeddable social-proof widget makers paste into their own site.
 *
 *   <script async src="https://directory.example/widgets/acme.js" data-type="card" data-theme="light"></script>
 *
 * The response is self-contained JavaScript with the product's public data embedded as JSON (no second request, so
 * no CORS and no cookies). It renders inside a Shadow DOM using textContent only (never innerHTML with data), so
 * neither the host page's CSS nor the listing's text can break out. Widget styles beyond `badge` and removing the
 * credit line are plan features of the product's owner (config/monetization.php `features`).
 */
class WidgetScriptController extends Controller
{
    private const CACHE_SECONDS = 600;

    public function show(string $slug, PlanFeatures $features): Response
    {
        $product = Product::query()
            ->where('slug', $slug)
            ->where('status', ProductStatus::Published->value)
            ->first(['id', 'name', 'slug', 'tagline', 'logo_path', 'votes_count', 'rating_avg', 'reviews_count', 'owner_id', 'updated_at']);

        if ($product === null) {
            return $this->js('/* widget: listing not found or not published */', 404, 60);
        }

        $data = Cache::remember("widget:v1:{$product->id}", self::CACHE_SECONDS, fn () => $this->payload($product, $features));

        $json = json_encode($data, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);

        return $this->js(str_replace('__WIDGET_DATA__', $json, self::SCRIPT));
    }

    /** @return array<string, mixed> */
    private function payload(Product $product, PlanFeatures $features): array
    {
        $plan = $features->forProduct($product);

        $reviews = in_array('reviews', $plan['widget_types'], true) || in_array('card', $plan['widget_types'], true)
            ? DB::table('reviews')
                ->join('users', 'users.id', '=', 'reviews.user_id')
                ->where('reviews.product_id', $product->id)
                ->whereNull('reviews.hidden_at')
                ->whereNull('reviews.deleted_at')
                ->where('reviews.rating', '>=', 4)
                ->orderByDesc('reviews.helpful_count')
                ->orderByDesc('reviews.created_at')
                ->limit(3)
                ->get(['reviews.rating', 'reviews.title', 'reviews.body', 'users.name'])
                ->map(fn ($r) => [
                    'rating' => (int) $r->rating,
                    'text' => Str::limit(trim(strip_tags((string) ($r->title ?: $r->body))), 140),
                    // First name + initial only: reviewers did not agree to have their full name on third-party sites.
                    'author' => $this->shortName((string) $r->name),
                ])->values()->all()
            : [];

        $monitor = $plan['uptime_monitoring']
            ? UptimeMonitor::query()->where('product_id', $product->id)->where('enabled', true)->first(['status'])
            : null;

        $productUrl = url("/products/{$product->slug}").'?ref=widget';
        // Absolute: the widget runs on the maker's domain, where a root-relative path would point at their own site.
        $logo = \App\Domain\Catalog\Presenters\ProductCardPresenter::logoUrl($product->logo_path);

        return [
            'name' => (string) $product->name,
            'tagline' => (string) ($product->tagline ?? ''),
            'logo' => $logo !== null ? url($logo) : null,
            'votes' => (int) $product->votes_count,
            'rating' => $product->rating_avg !== null ? round((float) $product->rating_avg, 1) : null,
            'reviewsCount' => (int) $product->reviews_count,
            'reviews' => $reviews,
            'status' => $monitor?->status === UptimeMonitor::UP ? 'up' : ($monitor?->status === UptimeMonitor::DOWN ? 'down' : null),
            'url' => $productUrl,
            'reviewUrl' => url("/products/{$product->slug}").'?ref=widget#reviews',
            'site' => (string) config('app.name', 'Directory'),
            'types' => array_values($plan['widget_types']),
            'branded' => ! $plan['widget_unbranded'],
        ];
    }

    private function shortName(string $name): string
    {
        $parts = preg_split('/\s+/', trim($name)) ?: [];
        $first = $parts[0] ?? 'A user';
        $last = count($parts) > 1 ? mb_substr((string) end($parts), 0, 1).'.' : '';

        return trim(Str::limit($first, 20, '').' '.$last);
    }

    private function js(string $body, int $status = 200, int $maxAge = self::CACHE_SECONDS): Response
    {
        return response($body, $status, [
            'Content-Type' => 'application/javascript; charset=utf-8',
            'Cache-Control' => "public, max-age={$maxAge}",
            'X-Content-Type-Options' => 'nosniff',
            'Cross-Origin-Resource-Policy' => 'cross-origin',
            'Access-Control-Allow-Origin' => '*',
        ]);
    }

    /** The widget runtime. Data goes in via __WIDGET_DATA__ (JSON with <, >, &, ' and " hex-escaped). */
    private const SCRIPT = <<<'JS'
(function () {
  "use strict";
  var D = __WIDGET_DATA__;
  var script = document.currentScript;
  var opts = script ? script.dataset : {};
  var type = (opts.type || "badge").toLowerCase();
  if (D.types.indexOf(type) === -1) type = "badge";
  var dark = (opts.theme || "light").toLowerCase() === "dark";

  var host = document.createElement("div");
  host.setAttribute("data-directory-widget", "");
  var target = opts.target ? document.querySelector(opts.target) : null;
  if (target) { target.appendChild(host); }
  else if (script && script.parentNode) { script.parentNode.insertBefore(host, script.nextSibling); }
  else { document.body.appendChild(host); }

  var root = host.attachShadow ? host.attachShadow({ mode: "open" }) : host;
  var c = dark
    ? { bg: "#18181b", fg: "#fafafa", mute: "#a1a1aa", line: "#3f3f46", soft: "#27272a" }
    : { bg: "#ffffff", fg: "#18181b", mute: "#6b665f", line: "#e8e6e1", soft: "#faf9f7" };

  var style = document.createElement("style");
  style.textContent =
    ":host{all:initial;display:inline-block}" +
    "a{text-decoration:none;color:inherit}" +
    ".w{font:14px/1.4 system-ui,-apple-system,Segoe UI,Roboto,sans-serif;color:" + c.fg + ";background:" + c.bg + ";border:1px solid " + c.line + ";border-radius:12px;box-shadow:0 1px 2px rgba(0,0,0,.05);display:inline-flex;flex-direction:column;gap:10px;padding:12px 14px;max-width:360px;box-sizing:border-box}" +
    ".row{display:flex;align-items:center;gap:10px}" +
    ".logo{width:36px;height:36px;border-radius:8px;object-fit:cover;flex:none;background:" + c.soft + "}" +
    ".ph{width:36px;height:36px;border-radius:8px;flex:none;background:#F15A29;color:#fff;font-weight:700;display:flex;align-items:center;justify-content:center}" +
    ".name{font-weight:700;font-size:15px}" +
    ".tag{color:" + c.mute + ";font-size:12px;margin-top:2px}" +
    ".stats{display:flex;gap:12px;align-items:center;font-size:13px;flex-wrap:wrap}" +
    ".stars{color:#f59e0b;letter-spacing:1px}" +
    ".votes{font-weight:700;color:#F15A29}" +
    ".pill{font-size:11px;font-weight:600;border-radius:999px;padding:2px 8px;display:inline-flex;align-items:center;gap:5px;border:1px solid " + c.line + "}" +
    ".dot{width:7px;height:7px;border-radius:50%}" +
    ".q{border-top:1px solid " + c.line + ";padding-top:8px;font-size:13px}" +
    ".q .by{color:" + c.mute + ";font-size:12px;margin-top:3px}" +
    ".credit{color:" + c.mute + ";font-size:11px}" +
    ".cta{font-size:12px;font-weight:600;color:#F15A29}";
  root.appendChild(style);

  function el(tag, cls, text) {
    var e = document.createElement(tag);
    if (cls) e.className = cls;
    if (text != null) e.textContent = String(text);
    return e;
  }
  function stars(n) {
    var r = Math.round(n), s = "";
    for (var i = 0; i < 5; i++) s += i < r ? "\u2605" : "\u2606";
    return s;
  }

  var w = el("a", "w");
  w.href = D.url;
  w.target = "_blank";
  w.rel = "noopener";
  w.setAttribute("aria-label", D.name + " on " + D.site);

  var head = el("div", "row");
  if (D.logo) {
    var img = el("img", "logo");
    img.src = D.logo; img.alt = ""; img.loading = "lazy";
    head.appendChild(img);
  } else {
    head.appendChild(el("div", "ph", (D.name || "?").charAt(0).toUpperCase()));
  }
  var title = el("div");
  title.appendChild(el("div", "name", D.name));
  title.appendChild(el("div", "tag", type === "badge" ? "Featured on " + D.site : D.tagline));
  head.appendChild(title);
  w.appendChild(head);

  var stats = el("div", "stats");
  stats.appendChild(el("span", "votes", "\u25B2 " + D.votes.toLocaleString() + " upvotes"));
  if (D.rating !== null && D.reviewsCount > 0) {
    var rt = el("span");
    rt.appendChild(el("span", "stars", stars(D.rating)));
    rt.appendChild(document.createTextNode(" " + D.rating.toFixed(1) + " (" + D.reviewsCount + ")"));
    stats.appendChild(rt);
  }
  if (D.status && type !== "badge") {
    var p = el("span", "pill");
    var dot = el("span", "dot");
    dot.style.background = D.status === "up" ? "#10b981" : "#ef4444";
    p.appendChild(dot);
    p.appendChild(document.createTextNode(D.status === "up" ? "Operational" : "Investigating issues"));
    stats.appendChild(p);
  }
  w.appendChild(stats);

  if (type !== "badge" && D.reviews.length) {
    var list = type === "reviews" ? D.reviews : D.reviews.slice(0, 1);
    for (var i = 0; i < list.length; i++) {
      var q = el("div", "q");
      q.appendChild(el("div", null, "\u201C" + list[i].text + "\u201D"));
      q.appendChild(el("div", "by", stars(list[i].rating) + "  \u2014 " + list[i].author));
      w.appendChild(q);
    }
  }
  if (type !== "badge") w.appendChild(el("div", "cta", D.reviewsCount > 0 ? "Read all reviews \u2192" : "Be the first to review \u2192"));
  if (D.branded && type !== "badge") w.appendChild(el("div", "credit", "Featured on " + D.site));

  root.appendChild(w);
})();
JS;
}
