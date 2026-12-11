<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Inertia\Inertia;
use Inertia\Response;

class ModerationController extends Controller
{
    public function __invoke(): Response
    {
        return Inertia::render('Moderation/Index');
    }
}
