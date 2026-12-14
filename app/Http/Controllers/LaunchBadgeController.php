<?php

namespace App\Http\Controllers;

use App\Domain\Launch\Actions\FinalizeDailyRanking;
use App\Domain\Launch\Models\Launch;
use App\Domain\Launch\Models\LaunchRanking;
use Illuminate\Http\Response;

/**
 * Renders an embeddable SVG award badge for a finalized launch award (`product_of_the_day` or `top_5`).
 * Returns 404 when the launch has not been finalized or did not earn an award.
 */
class LaunchBadgeController extends Controller
{
    public function show(string $launch): Response
    {
        $record = ctype_digit($launch)
            ? Launch::query()->with('product:id,name')->find((int) $launch)
            : Launch::query()->with('product:id,name')->where('slug', $launch)->first();

        if ($record === null || $record->finalized_at === null) {
            abort(404);
        }

        $ranking = LaunchRanking::query()
            ->where('launch_id', $record->id)
            ->whereNotNull('badge')
            ->orderBy('rank')
            ->first();

        if ($ranking === null) {
            abort(404);
        }

        $isTop = $ranking->badge === FinalizeDailyRanking::BADGE_PRODUCT_OF_THE_DAY;
        $headline = $isTop ? '#1 Product of the Day' : "#{$ranking->rank} Top 5 of the Day";
        $accent = $isTop ? '#4f46e5' : '#0f766e';
        $productName = $this->escape(mb_strimwidth((string) ($record->product?->name ?? 'Product'), 0, 34, '…'));
        $date = $this->escape($ranking->date->toDateString());
        $headlineEsc = $this->escape($headline);

        $svg = <<<SVG
<svg xmlns="http://www.w3.org/2000/svg" width="260" height="58" viewBox="0 0 260 58" role="img" aria-label="{$headlineEsc} - {$productName}">
  <rect x="0.5" y="0.5" width="259" height="57" rx="10" fill="#ffffff" stroke="{$accent}" stroke-width="1.5"/>
  <rect x="8" y="8" width="42" height="42" rx="8" fill="{$accent}"/>
  <text x="29" y="34" text-anchor="middle" font-family="Inter,system-ui,-apple-system,sans-serif" font-size="16" font-weight="700" fill="#ffffff">#{$ranking->rank}</text>
  <text x="60" y="23" font-family="Inter,system-ui,-apple-system,sans-serif" font-size="11" font-weight="700" fill="{$accent}">{$headlineEsc}</text>
  <text x="60" y="39" font-family="Inter,system-ui,-apple-system,sans-serif" font-size="12" font-weight="600" fill="#0f172a">{$productName}</text>
  <text x="60" y="51" font-family="Inter,system-ui,-apple-system,sans-serif" font-size="9.5" fill="#64748b">AI SaaS Directory · {$date}</text>
</svg>
SVG;

        return response($svg, 200, [
            'Content-Type' => 'image/svg+xml; charset=utf-8',
            'Cache-Control' => 'public, max-age=86400',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    private function escape(string $value): string
    {
        return htmlspecialchars($value, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }
}
