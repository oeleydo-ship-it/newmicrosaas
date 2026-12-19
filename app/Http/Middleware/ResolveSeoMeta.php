<?php

namespace App\Http\Middleware;

use App\Support\Seo\SeoMeta;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Support\Header;
use Symfony\Component\HttpFoundation\Response;

/**
 * Adds the resolved head tags (SeoMeta) to Inertia JSON responses as the `seo_meta` prop, so <SeoHead> can
 * update them on client-side navigation. First page loads get the same array from the root Blade view.
 * Partial reloads are left alone: the client keeps the meta it already has.
 */
class ResolveSeoMeta
{
    public function __construct(private readonly SeoMeta $meta) {}

    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        if (! $response instanceof JsonResponse
            || $response->headers->get(Header::INERTIA) !== 'true'
            || $request->headers->has(Header::PARTIAL_COMPONENT)) {
            return $response;
        }

        $page = $response->getData(true);
        if (is_array($page) && is_array($page['props'] ?? null)) {
            $page['props']['seo_meta'] = $this->meta->forPage($page, $request);
            $response->setData($page);
        }

        return $response;
    }
}
