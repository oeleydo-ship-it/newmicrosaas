<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Votes are counted incrementally; this repairs any drift from product_votes (the source of truth).
Schedule::command('community:reconcile-votes')->dailyAt('03:30')->onOneServer()->withoutOverlapping();
Schedule::command('community:recalc-ratings')->dailyAt('03:45')->onOneServer()->withoutOverlapping();
Schedule::command('launches:activate')->everyMinute()->onOneServer()->withoutOverlapping();
