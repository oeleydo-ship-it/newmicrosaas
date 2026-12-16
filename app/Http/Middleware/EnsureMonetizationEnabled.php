<?php

namespace App\Http\Middleware;

use App\Domain\Billing\Services\Monetization;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Gates the entire monetization module: when disabled, all billing/webhook routes return 404. */
class EnsureMonetizationEnabled
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! Monetization::isEnabled()) {
            abort(404);
        }

        return $next($request);
    }
}
