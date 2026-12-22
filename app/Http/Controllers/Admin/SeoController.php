<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\SeoAudit;
use App\Services\SeoAuditService;
use Illuminate\Http\Request;

class SeoController extends Controller
{
    public function index(Request $request, SeoAuditService $service)
    {
        $audits = SeoAudit::query()
            ->when($request->query('grade') === 'bad', fn ($q) => $q->where('score', '<', 50))
            ->when($request->query('grade') === 'ok', fn ($q) => $q->whereBetween('score', [50, 79]))
            ->when($request->query('grade') === 'good', fn ($q) => $q->where('score', '>=', 80))
            ->when($request->query('q'), fn ($q, $t) => $q->where('label', 'like', '%'.addcslashes($t, '%_\\').'%'))
            ->orderBy('score', $request->query('sort') === 'best' ? 'desc' : 'asc')
            ->paginate(30)->withQueryString();

        $all = SeoAudit::query();
        $siteChecks = $service->siteChecks();
        $sitePassed = collect($siteChecks)->sum(fn ($c) => match ($c['status']) { 'pass' => 1, 'warn' => 0.5, default => 0 });
        $scanned = (clone $all)->exists();
        $pagesAvg = $scanned ? (int) round((clone $all)->avg('score')) : null;
        $techScore = count($siteChecks) ? (int) round($sitePassed / count($siteChecks) * 100) : 0;

        // Most common failing checks across all pages = what to fix first.
        $issues = [];
        foreach (SeoAudit::query()->select('checks')->cursor() as $audit) {
            foreach ($audit->checks as $c) {
                if ($c['status'] !== 'pass') {
                    $issues[$c['label']] = ($issues[$c['label']] ?? 0) + 1;
                }
            }
        }
        arsort($issues);

        return view('admin.seo.index', [
            'audits' => $audits,
            'siteChecks' => $siteChecks,
            'siteScore' => $scanned ? (int) round($pagesAvg * 0.7 + $techScore * 0.3) : null,
            'pagesAvg' => $pagesAvg,
            'techScore' => $techScore,
            'counts' => [
                'total' => (clone $all)->count(),
                'good' => (clone $all)->where('score', '>=', 80)->count(),
                'ok' => (clone $all)->whereBetween('score', [50, 79])->count(),
                'bad' => (clone $all)->where('score', '<', 50)->count(),
            ],
            'issues' => array_slice($issues, 0, 8, true),
            'lastScan' => SeoAudit::max('updated_at'),
        ]);
    }

    public function show(SeoAudit $audit)
    {
        $audit->load('auditable');

        return view('admin.seo.show', compact('audit'));
    }

    public function rescan(SeoAudit $audit, SeoAuditService $service)
    {
        $audit->auditable
            ? $service->auditModel($audit->auditable)
            : $service->audit($audit->url, $audit->label, null, null, 150);

        return redirect()->route('admin.seo.show', $audit)->with('success', 'Page re-scanned.');
    }

    public function scanAll(SeoAuditService $service)
    {
        @set_time_limit(600);
        $count = $service->auditAll();

        return redirect()->route('admin.seo.index')->with('success', "Scanned {$count} pages.");
    }
}
