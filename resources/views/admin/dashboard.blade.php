@extends('layouts.admin')
@section('title', 'Dashboard')
@section('actions')
    <a class="btn btn-primary" href="{{ route('admin.movies.create') }}">+ Add movie</a>
@endsection

@section('content')
@php($trend = fn ($v) => $v === null ? '' : '<span class="trend '.($v >= 0 ? 'up' : 'down').'">'.($v >= 0 ? '▲' : '▼').' '.abs($v).'%</span>')
<div class="stats">
    <div class="stat"><span class="stat-label">Online now</span><strong class="stat-value live">{{ $online }}</strong><span class="muted">last 5 minutes</span></div>
    <div class="stat"><span class="stat-label">Visitors today</span><strong class="stat-value">{{ number_format($today['visitors']) }}</strong><span class="muted">{{ number_format($today['views']) }} page views</span></div>
    <div class="stat"><span class="stat-label">Visitors (30 days)</span><strong class="stat-value">{{ number_format($month['visitors']) }}</strong>{!! $trend($month['visitors_change']) !!}</div>
    <div class="stat"><span class="stat-label">Page views (30 days)</span><strong class="stat-value">{{ number_format($month['views']) }}</strong>{!! $trend($month['views_change']) !!}</div>
    <div class="stat"><span class="stat-label">Subscribers</span><strong class="stat-value">{{ number_format($counts['subscribers']) }}</strong><a href="{{ route('admin.subscribers.index') }}">Manage</a></div>
    <div class="stat"><span class="stat-label">Site SEO score</span><strong class="stat-value">@include('admin.partials.score', ['score' => $seoAverage])</strong><a href="{{ route('admin.seo.index') }}">Checklist</a></div>
</div>

<div class="panel">
    <div class="panel-head"><h2>Traffic – last 30 days</h2><a href="{{ route('admin.analytics') }}">Full report →</a></div>
    @include('admin.partials.chart', ['daily' => $daily])
</div>

<div class="grid-2">
    <div class="panel">
        <div class="panel-head"><h2>Top pages (30 days)</h2></div>
        <table class="table">
            <thead><tr><th>Page</th><th class="num">Views</th><th class="num">Visitors</th></tr></thead>
            <tbody>
            @forelse($topPages as $p)
                <tr><td class="truncate"><a href="{{ url($p->label) }}" target="_blank" rel="noopener">{{ rawurldecode($p->label) }}</a></td><td class="num">{{ $p->views }}</td><td class="num">{{ $p->visitors }}</td></tr>
            @empty
                <tr><td colspan="3" class="muted">No visits recorded yet.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>

    <div class="panel">
        <div class="panel-head"><h2>Content</h2><a href="{{ route('admin.movies.index') }}">All →</a></div>
        <ul class="kv">
            <li><span>Total titles</span><strong>{{ $counts['movies'] }}</strong></li>
            <li><span>Published</span><strong>{{ $counts['published'] }}</strong></li>
            <li><span>Drafts (to review)</span><strong><a href="{{ route('admin.movies.index', ['status' => 'draft']) }}">{{ $counts['drafts'] }}</a></strong></li>
            <li><span>Unread messages</span><strong><a href="{{ route('admin.messages.index', ['status' => 'unread']) }}">{{ $counts['unread'] }}</a></strong></li>
        </ul>
        <h3>Most watched</h3>
        <ol class="simple-list">
            @foreach($popular as $m)<li><a href="{{ route('admin.movies.edit', $m) }}">{{ $m->title }}</a> <span class="muted">{{ number_format($m->views) }} views</span></li>@endforeach
        </ol>
    </div>
</div>

<div class="grid-2">
    <div class="panel">
        <div class="panel-head"><h2>Pages that need SEO work</h2><a href="{{ route('admin.seo.index') }}">All →</a></div>
        <ul class="simple-list">
            @forelse($seoWorst as $a)
                <li>@include('admin.partials.score', ['score' => $a->score]) <a href="{{ route('admin.seo.show', $a) }}">{{ $a->label }}</a></li>
            @empty
                <li class="muted">No scan yet. <a href="{{ route('admin.seo.index') }}">Run the SEO scan</a>.</li>
            @endforelse
        </ul>
    </div>
    <div class="panel">
        <div class="panel-head"><h2>Latest messages</h2><a href="{{ route('admin.messages.index') }}">All →</a></div>
        <ul class="simple-list">
            @forelse($messages as $msg)
                <li @class(['unread' => ! $msg->read_at])><span class="tag-sm tag-{{ $msg->type }}">{{ $msg->type }}</span> <a href="{{ route('admin.messages.show', $msg) }}">{{ $msg->subject ?: \Illuminate\Support\Str::limit($msg->message, 60) }}</a> <span class="muted">{{ $msg->created_at->diffForHumans() }}</span></li>
            @empty
                <li class="muted">No messages yet.</li>
            @endforelse
        </ul>
    </div>
</div>
@endsection
