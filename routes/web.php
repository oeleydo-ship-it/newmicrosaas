<?php

use App\Http\Controllers\Admin;
use App\Http\Controllers\NewsletterController;
use App\Http\Controllers\ProfileController;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

Route::get('/', App\Http\Controllers\HomeController::class)->name('home');

Route::post('/newsletter', [NewsletterController::class, 'subscribe'])->middleware('throttle:5,1')->name('newsletter.subscribe');
Route::get('/newsletter/confirm/{token}', [NewsletterController::class, 'confirm'])->name('newsletter.confirm');
Route::get('/newsletter/unsubscribe/{token}', [NewsletterController::class, 'unsubscribe'])->name('newsletter.unsubscribe');

Route::get('/dashboard', function () {
    return Inertia::render('Dashboard');
})->middleware(['auth', 'verified'])->name('dashboard');

Route::middleware('auth')->group(function () {
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');
});

// Placeholder until the submission flow (later task); proves verified-email gating.
Route::post('/submit', fn () => response()->noContent())
    ->middleware(['auth', 'verified', 'can:products.submit'])
    ->name('submit');

Route::middleware(['auth', 'verified', 'role:admin,super_admin'])->prefix('admin')->name('admin.')->group(function () {
    Route::get('/', Admin\DashboardController::class)->name('dashboard');
    Route::get('/settings', Admin\SettingsController::class)->name('settings');
});

Route::get('/moderation', Admin\ModerationController::class)
    ->middleware(['auth', 'verified', 'role:moderator,admin,super_admin'])
    ->name('moderation.index');

require __DIR__.'/auth.php';
