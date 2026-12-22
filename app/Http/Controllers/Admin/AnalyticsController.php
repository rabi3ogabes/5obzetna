<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Visit;
use App\Services\StatsService;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;

class AnalyticsController extends Controller
{
    public const RANGES = ['today' => 'Today', '7' => 'Last 7 days', '30' => 'Last 30 days', '90' => 'Last 90 days', '365' => 'Last 12 months'];

    public function __invoke(Request $request, StatsService $stats)
    {
        $range = array_key_exists($request->query('range'), self::RANGES) ? $request->query('range') : '30';
        $to = CarbonImmutable::now();
        $from = $range === 'today' ? $to->startOfDay() : $to->subDays((int) $range - 1)->startOfDay();

        return view('admin.analytics', [
            'range' => $range,
            'ranges' => self::RANGES,
            'summary' => $stats->summary($from, $to),
            'online' => $stats->online(),
            'daily' => $stats->daily($from, $to),
            'pages' => $stats->top('path', $from, $to, 20),
            'referrers' => $stats->top('referrer_host', $from, $to),
            'utm' => $stats->top('utm_source', $from, $to),
            'devices' => $stats->top('device', $from, $to, 5),
            'browsers' => $stats->top('browser', $from, $to, 8),
            'os' => $stats->top('os', $from, $to, 8),
            'countries' => $stats->top('country', $from, $to),
            'recent' => Visit::query()->latest('id')->take(15)->get(),
        ]);
    }
}
