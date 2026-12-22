@extends('layouts.admin')
@section('title', 'SEO: '.$audit->label)
@section('actions')
    <form method="post" action="{{ route('admin.seo.rescan', $audit) }}">@csrf<button class="btn" type="submit">↻ Re-scan</button></form>
    @if($audit->auditable)
        @php($editRoute = match (true) { $audit->auditable instanceof \App\Models\Movie => route('admin.movies.edit', $audit->auditable), $audit->auditable instanceof \App\Models\Category => route('admin.categories.edit', $audit->auditable), $audit->auditable instanceof \App\Models\Page => route('admin.pages.edit', $audit->auditable), default => null })
        @if($editRoute)<a class="btn btn-primary" href="{{ $editRoute }}">Edit content</a>@endif
    @endif
@endsection

@section('content')
<p><a href="{{ route('admin.seo.index') }}">← SEO checklist</a></p>
<div class="panel">
    <div class="score-head">
        @include('admin.partials.score', ['score' => $audit->score])
        <div>
            <strong>{{ $audit->label }}</strong><br>
            <a href="{{ $audit->url }}" target="_blank" rel="noopener" dir="ltr">{{ rawurldecode($audit->url) }}</a>
            <p class="muted small">Scanned {{ $audit->updated_at->diffForHumans() }}</p>
        </div>
    </div>
    @include('admin.partials.checklist', ['checks' => $audit->checks])
</div>
@endsection
