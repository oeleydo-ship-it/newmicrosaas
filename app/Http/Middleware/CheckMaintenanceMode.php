<?php

namespace App\Http\Middleware;

use App\Domain\Admin\Services\Settings;
use App\Domain\Identity\Models\Role;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Platform maintenance mode controlled by `platform_settings.maintenance_mode`.
 * Lets admins and super_admins through, plus /login, /logout, /up, and /admin*.
 */
class CheckMaintenanceMode
{
    public function __construct(private readonly Settings $settings) {}

    public function handle(Request $request, Closure $next): Response
    {
        if (! (bool) $this->settings->get('maintenance_mode', false)) {
            return $next($request);
        }

        if ($request->is('up', 'login', 'logout', 'admin', 'admin/*')) {
            return $next($request);
        }

        $user = $request->user();
        if ($user !== null && $user->hasAnyRole([Role::ADMIN, Role::SUPER_ADMIN])) {
            return $next($request);
        }

        if ($request->expectsJson()) {
            return response()->json(['message' => 'The platform is currently undergoing maintenance.'], 503);
        }

        return response('The platform is currently undergoing maintenance. Please check back shortly.', 503, [
            'Content-Type' => 'text/plain; charset=utf-8',
            'Retry-After' => '300',
        ]);
    }
}
