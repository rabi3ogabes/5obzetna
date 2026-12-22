<?php

namespace App\Services;

use App\Models\Visit;
use Carbon\CarbonImmutable;
use Carbon\CarbonPeriod;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class StatsService
{
    public function summary(CarbonImmutable $from, CarbonImmutable $to): array
    {
        $q = Visit::query()->whereBetween('created_at', [$from, $to]);

        $views = (clone $q)->count();
        $visitors = (clone $q)->distinct()->count('visitor_hash');
        $sessions = (clone $q)->whereNotNull('session_hash')->distinct()->count('session_hash');

        // Previous period of the same length for the trend arrows.
        $length = $from->diffInSeconds($to);
        $pq = Visit::query()->whereBetween('created_at', [$from->subSeconds($length), $from]);
        $prevViews = (clone $pq)->count();
        $prevVisitors = (clone $pq)->distinct()->count('visitor_hash');

        return [
            'views' => $views,
            'visitors' => $visitors,
            'sessions' => $sessions,
            'pages_per_session' => $sessions ? round($views / $sessions, 1) : 0,
            'views_change' => $this->change($views, $prevViews),
            'visitors_change' => $this->change($visitors, $prevVisitors),
        ];
    }

    public function online(): int
    {
        return Visit::query()->where('created_at', '>=', now()->subMinutes(5))->distinct()->count('visitor_hash');
    }

    /** Daily views & unique visitors, zero-filled. */
    public function daily(CarbonImmutable $from, CarbonImmutable $to): Collection
    {
        $dateExpr = DB::connection()->getDriverName() === 'sqlite' ? 'date(created_at)' : 'DATE(created_at)';
        $rows = Visit::query()->whereBetween('created_at', [$from, $to])
            ->selectRaw("{$dateExpr} as d, count(*) as views, count(distinct visitor_hash) as visitors")
            ->groupBy('d')->get()->keyBy('d');

        return collect(CarbonPeriod::create($from->startOfDay(), '1 day', $to->startOfDay()))->map(fn ($day) => [
            'date' => $day->toDateString(),
            'views' => (int) ($rows[$day->toDateString()]->views ?? 0),
            'visitors' => (int) ($rows[$day->toDateString()]->visitors ?? 0),
        ])->values();
    }

    public function top(string $column, CarbonImmutable $from, CarbonImmutable $to, int $limit = 10): Collection
    {
        return Visit::query()->whereBetween('created_at', [$from, $to])->whereNotNull($column)
            ->select($column.' as label', DB::raw('count(*) as views'), DB::raw('count(distinct visitor_hash) as visitors'))
            ->groupBy($column)->orderByDesc('views')->limit($limit)->get();
    }

    private function change(int $now, int $before): ?float
    {
        return $before > 0 ? round(($now - $before) / $before * 100, 1) : null;
    }
}
