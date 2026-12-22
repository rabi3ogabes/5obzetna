<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ContactMessage;
use App\Models\Movie;
use App\Models\SeoAudit;
use App\Models\Subscriber;
use App\Services\StatsService;
use Carbon\CarbonImmutable;

class DashboardController extends Controller
{
    public function __invoke(StatsService $stats)
    {
        $to = CarbonImmutable::now();
        $from = $to->subDays(29)->startOfDay();

        return view('admin.dashboard', [
            'today' => $stats->summary($to->startOfDay(), $to),
            'month' => $stats->summary($from, $to),
            'online' => $stats->online(),
            'daily' => $stats->daily($from, $to),
            'topPages' => $stats->top('path', $from, $to, 8),
            'counts' => [
                'movies' => Movie::count(),
                'published' => Movie::query()->published()->count(),
                'drafts' => Movie::where('is_published', false)->count(),
                'subscribers' => Subscriber::active()->count(),
                'unread' => ContactMessage::whereNull('read_at')->count(),
            ],
            'seoAverage' => SeoAudit::exists() ? (int) round(SeoAudit::avg('score')) : null,
            'seoWorst' => SeoAudit::query()->orderBy('score')->take(5)->get(),
            'popular' => Movie::query()->orderByDesc('views')->take(5)->get(),
            'messages' => ContactMessage::query()->latest()->take(5)->get(),
        ]);
    }
}
