<?php

use App\Models\Visit;
use Illuminate\Support\Facades\Schedule;

// Run with a single cron entry: * * * * * php /path/to/artisan schedule:run >> /dev/null 2>&1
Schedule::command('site:seo-audit')->dailyAt('04:00')->withoutOverlapping();
Schedule::call(fn () => Visit::query()->where('created_at', '<', now()->subDays(400))->delete())->daily()->name('prune-visits');
Schedule::command('queue:prune-failed --hours=168')->daily();
