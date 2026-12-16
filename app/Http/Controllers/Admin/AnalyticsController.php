<?php

namespace App\Http\Controllers\Admin;

use App\Domain\Admin\Models\AiUsageLog;
use App\Domain\Extraction\Models\ExtractionJob;
use App\Http\Controllers\Controller;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class AnalyticsController extends Controller
{
    public function index(): Response
    {
        $daily = DB::table('analytics_daily_aggregates')
            ->whereDate('date', '>=', now('UTC')->subDays(30)->toDateString())
            ->selectRaw('date, sum(views)::int as views, sum(unique_visitors)::int as unique_visitors, sum(outbound_clicks)::int as outbound_clicks')
            ->groupBy('date')
            ->orderBy('date')
            ->get()
            ->map(fn ($r) => [
                'date' => (string) $r->date,
                'views' => (int) $r->views,
                'unique_visitors' => (int) $r->unique_visitors,
                'outbound_clicks' => (int) $r->outbound_clicks,
            ])
            ->values()
            ->all();

        $aiTotals = [
            'extraction_tokens_in' => (int) ExtractionJob::query()->sum('ai_tokens_in'),
            'extraction_tokens_out' => (int) ExtractionJob::query()->sum('ai_tokens_out'),
            'extraction_cost_micros' => (int) ExtractionJob::query()->sum('ai_cost_micros'),
            'logged_tokens_in' => (int) AiUsageLog::query()->sum('input_tokens'),
            'logged_tokens_out' => (int) AiUsageLog::query()->sum('output_tokens'),
            'logged_cost_micros' => (int) AiUsageLog::query()->sum('estimated_cost_micros'),
        ];

        return Inertia::render('Admin/Analytics', [
            'daily' => $daily,
            'ai_totals' => $aiTotals,
        ]);
    }
}
