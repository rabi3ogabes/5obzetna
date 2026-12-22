@extends('layouts.admin')
@section('title', 'SEO checklist')
@section('actions')
    <form method="post" action="{{ route('admin.seo.scan') }}">@csrf<button class="btn btn-primary" type="submit" data-loading="Scanning…">↻ Scan whole site</button></form>
@endsection

@section('content')
<div class="stats">
    <div class="stat stat-big"><span class="stat-label">Website SEO score</span><strong class="stat-value">@include('admin.partials.score', ['score' => $siteScore])</strong><span class="muted">70% pages + 30% technical</span></div>
    <div class="stat"><span class="stat-label">Average page score</span><strong class="stat-value">@include('admin.partials.score', ['score' => $pagesAvg])</strong></div>
    <div class="stat"><span class="stat-label">Technical score</span><strong class="stat-value">@include('admin.partials.score', ['score' => $techScore])</strong></div>
    <div class="stat"><span class="stat-label">Pages scanned</span><strong class="stat-value">{{ $counts['total'] }}</strong><span class="muted">{{ $lastScan ? 'last scan '.\Illuminate\Support\Carbon::parse($lastScan)->diffForHumans() : 'never scanned' }}</span></div>
</div>

<div class="grid-2">
    <div class="panel">
        <h2>Website technical checklist</h2>
        @include('admin.partials.checklist', ['checks' => $siteChecks])
    </div>
    <div class="panel">
        <h2>Fix these first</h2>
        <p class="muted small">Most common problems across all scanned pages.</p>
        @if($issues)
            <ul class="bars">@foreach($issues as $label => $n)<li><span class="bar-label">{{ $label }}</span><meter min="0" max="{{ max(1, $counts['total']) }}" value="{{ $n }}"></meter><span class="bar-num">{{ $n }}</span></li>@endforeach</ul>
        @else
            <p class="muted">No issues found{{ $counts['total'] ? '' : ' — run a scan first' }}.</p>
        @endif
        <h3>How to rank on Google</h3>
        <ol class="small tips">
            <li>Add your site to <strong>Google Search Console</strong>, paste the verification code in Settings, and submit <code>{{ route('sitemap.index') }}</code>.</li>
            <li>Write a unique description (150+ words) for every title — never copy text from other sites.</li>
            <li>Set a focus keyword per page (e.g. “مسلسلات تونسية”) and use it in the title and description.</li>
            <li>Upload posters (2:3) and backdrops; fill year, cast and genres — they feed the structured data.</li>
            <li>Keep the site on HTTPS, fast and mobile friendly; publish new content regularly.</li>
        </ol>
    </div>
</div>

<div class="panel">
    <div class="panel-head">
        <h2>Pages</h2>
        <nav class="seg">
            <a href="{{ route('admin.seo.index') }}" @class(['active' => ! request('grade')])>All ({{ $counts['total'] }})</a>
            <a href="{{ route('admin.seo.index', ['grade' => 'bad']) }}" @class(['active' => request('grade') === 'bad'])>Poor ({{ $counts['bad'] }})</a>
            <a href="{{ route('admin.seo.index', ['grade' => 'ok']) }}" @class(['active' => request('grade') === 'ok'])>Needs work ({{ $counts['ok'] }})</a>
            <a href="{{ route('admin.seo.index', ['grade' => 'good']) }}" @class(['active' => request('grade') === 'good'])>Good ({{ $counts['good'] }})</a>
        </nav>
    </div>
    <form class="filters" method="get"><input type="hidden" name="grade" value="{{ request('grade') }}"><input type="search" name="q" value="{{ request('q') }}" placeholder="Filter pages…"><button class="btn" type="submit">Filter</button></form>
    <table class="table">
        <thead><tr><th>Score</th><th>Page</th><th>Failed / warnings</th><th>Scanned</th><th></th></tr></thead>
        <tbody>
        @forelse($audits as $a)
            @php($c = collect($a->checks)->countBy('status'))
            <tr>
                <td>@include('admin.partials.score', ['score' => $a->score])</td>
                <td><a href="{{ route('admin.seo.show', $a) }}">{{ $a->label }}</a><br><span class="small muted truncate" dir="ltr">{{ rawurldecode($a->url) }}</span></td>
                <td><span class="ck-fail-txt">✕ {{ $c['fail'] ?? 0 }}</span> · <span class="ck-warn-txt">! {{ $c['warn'] ?? 0 }}</span></td>
                <td class="small">{{ $a->updated_at->diffForHumans() }}</td>
                <td class="actions"><a href="{{ route('admin.seo.show', $a) }}">Checklist</a></td>
            </tr>
        @empty
            <tr><td colspan="5" class="muted">No pages scanned yet — click “Scan whole site”.</td></tr>
        @endforelse
        </tbody>
    </table>
    {{ $audits->links('admin.partials.pagination') }}
</div>
@endsection
