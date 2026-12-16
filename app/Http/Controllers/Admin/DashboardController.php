<?php

namespace App\Http\Controllers\Admin;

use App\Domain\Admin\Models\AiUsageLog;
use App\Domain\Catalog\Enums\ProductStatus;
use App\Domain\Catalog\Models\Product;
use App\Domain\Community\Models\ReviewReport;
use App\Domain\Extraction\Models\ExtractionJob;
use App\Domain\Launch\Enums\LaunchStatus;
use App\Domain\Launch\Models\Launch;
use App\Domain\Submission\Models\Submission;
use App\Http\Controllers\Controller;
use App\Models\User;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    public function __invoke(): Response
    {
        $extractionCostMicros = (int) ExtractionJob::query()->sum('ai_cost_micros');
        $logCostMicros = (int) AiUsageLog::query()->sum('estimated_cost_micros');

        return Inertia::render('Admin/Overview', [
            'stats' => [
                'users' => User::query()->count(),
                'published_products' => Product::query()->where('status', ProductStatus::Published->value)->count(),
                'pending_submissions' => Submission::query()->where('status', 'submitted')->count(),
                'live_launches' => Launch::query()->where('status', LaunchStatus::Live->value)->count(),
                'failed_extractions' => ExtractionJob::query()->where('status', 'failed')->count(),
                'open_review_reports' => ReviewReport::query()->whereNull('resolved_at')->count(),
                'ai_cost_usd' => round(($extractionCostMicros + $logCostMicros) / 1_000_000, 4),
            ],
        ]);
    }
}
