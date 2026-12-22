@extends('layouts.admin')
@section('title', 'Visitors')
@section('actions')
    <nav class="seg">
        @foreach($ranges as $key => $label)
            <a href="{{ route('admin.analytics', ['range' => $key]) }}" @class(['active' => $range == $key])>{{ $label }}</a>
        @endforeach
    </nav>
@endsection

@section('content')
@php($trend = fn ($v) => $v === null ? '' : '<span class="trend '.($v >= 0 ? 'up' : 'down').'">'.($v >= 0 ? '▲' : '▼').' '.abs($v).'% vs previous period</span>')
<div class="stats">
    <div class="stat"><span class="stat-label">Online now</span><strong class="stat-value live">{{ $online }}</strong></div>
    <div class="stat"><span class="stat-label">Unique visitors</span><strong class="stat-value">{{ number_format($summary['visitors']) }}</strong>{!! $trend($summary['visitors_change']) !!}</div>
    <div class="stat"><span class="stat-label">Page views</span><strong class="stat-value">{{ number_format($summary['views']) }}</strong>{!! $trend($summary['views_change']) !!}</div>
    <div class="stat"><span class="stat-label">Sessions</span><strong class="stat-value">{{ number_format($summary['sessions']) }}</strong></div>
    <div class="stat"><span class="stat-label">Pages / session</span><strong class="stat-value">{{ $summary['pages_per_session'] }}</strong></div>
</div>

@if($range !== 'today')
<div class="panel">@include('admin.partials.chart', ['daily' => $daily])</div>
@endif

<div class="grid-2">
    <div class="panel">
        <h2>Top pages</h2>
        <table class="table">
            <thead><tr><th>Page</th><th class="num">Views</th><th class="num">Visitors</th></tr></thead>
            <tbody>@forelse($pages as $p)<tr><td class="truncate"><a href="{{ url($p->label) }}" target="_blank" rel="noopener">{{ rawurldecode($p->label) }}</a></td><td class="num">{{ $p->views }}</td><td class="num">{{ $p->visitors }}</td></tr>@empty<tr><td colspan="3" class="muted">No data.</td></tr>@endforelse</tbody>
        </table>
    </div>
    <div>
        @foreach(['referrers' => 'Traffic sources (referrers)', 'utm' => 'Campaigns (utm_source)', 'countries' => 'Countries'] as $var => $label)
        <div class="panel">
            <h2>{{ $label }}</h2>
            @include('admin.partials.bars', ['rows' => $$var, 'empty' => $var === 'countries' ? 'Country data needs Cloudflare (CF-IPCountry header).' : ($var === 'referrers' ? 'Direct traffic only so far.' : 'No campaign links used yet.')])
        </div>
        @endforeach
    </div>
</div>

<div class="grid-3">
    @foreach(['devices' => 'Devices', 'browsers' => 'Browsers', 'os' => 'Operating systems'] as $var => $label)
        <div class="panel"><h2>{{ $label }}</h2>@include('admin.partials.bars', ['rows' => $$var, 'empty' => 'No data.'])</div>
    @endforeach
</div>

<div class="panel">
    <h2>Latest visits</h2>
    <table class="table">
        <thead><tr><th>Time</th><th>Page</th><th>Source</th><th>Device</th><th>Browser</th></tr></thead>
        <tbody>
        @foreach($recent as $v)
            <tr><td>{{ $v->created_at->diffForHumans() }}</td><td class="truncate">{{ rawurldecode($v->path) }}</td><td>{{ $v->referrer_host ?? 'direct' }}</td><td>{{ $v->device }}</td><td>{{ $v->browser }} / {{ $v->os }}</td></tr>
        @endforeach
        </tbody>
    </table>
    <p class="muted small">Privacy: IP addresses are never stored. Visitors are counted with an anonymous hash that changes every day. Bots and your own admin visits are excluded.</p>
</div>
@endsection
