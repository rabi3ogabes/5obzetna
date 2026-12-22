<?php

use App\Models\AiGeneration;
use App\Models\Visit;
use App\Services\Ai\ImageDrafts;
use Illuminate\Support\Facades\Schedule;

// Run with a single cron entry: * * * * * php /path/to/artisan schedule:run >> /dev/null 2>&1
Schedule::command('site:seo-audit')->dailyAt('04:00')->withoutOverlapping();
Schedule::call(fn () => Visit::query()->where('created_at', '<', now()->subDays(400))->delete())->daily()->name('prune-visits');
Schedule::command('queue:prune-failed --hours=168')->daily();
Schedule::call(fn () => ImageDrafts::prune(48))->dailyAt('03:30')->name('prune-ai-drafts');
Schedule::call(fn () => AiGeneration::query()->where('created_at', '<', now()->subDays(180))->delete())->daily()->name('prune-ai-log');
