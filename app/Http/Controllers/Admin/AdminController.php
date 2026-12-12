<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Str;

/** Base for admin controllers: policy authorization + toast flashing. */
abstract class AdminController extends Controller
{
    use AuthorizesRequests;

    protected function toast(RedirectResponse $response, string $message, string $variant = 'success'): RedirectResponse
    {
        return $response->with('toast', ['id' => Str::random(8), 'message' => $message, 'variant' => $variant]);
    }
}
