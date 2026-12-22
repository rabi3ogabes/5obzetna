@extends('layouts.admin')
@section('title', 'Movies & series')
@section('actions')
    <a class="btn" href="{{ route('admin.import.index') }}">⤓ Import</a>
    <a class="btn btn-primary" href="{{ route('admin.movies.create') }}">+ Add</a>
@endsection

@section('content')
<form class="filters" method="get">
    <input type="search" name="q" value="{{ request('q') }}" placeholder="Search title…">
    <select name="type"><option value="">All types</option>@foreach(\App\Models\Movie::TYPES as $k => $v)<option value="{{ $k }}" @selected(request('type') === $k)>{{ $v }}</option>@endforeach</select>
    <select name="status"><option value="">Any status</option><option value="published" @selected(request('status') === 'published')>Published</option><option value="draft" @selected(request('status') === 'draft')>Draft</option></select>
    <select name="category"><option value="">All categories</option>@foreach($categories as $c)<option value="{{ $c->id }}" @selected(request('category') == $c->id)>{{ $c->name }}</option>@endforeach</select>
    <button class="btn" type="submit">Filter</button>
</form>

<form method="post" action="{{ route('admin.movies.bulk') }}" data-bulk>
    @csrf
    <div class="bulk-bar">
        <select name="action" required>
            <option value="">Bulk action…</option>
            <option value="publish">Publish</option><option value="unpublish">Unpublish</option>
            <option value="feature">Add to slider</option><option value="unfeature">Remove from slider</option>
            <option value="delete">Delete</option>
        </select>
        <button class="btn" type="submit" data-confirm="Apply this action to the selected items?">Apply</button>
        <span class="muted">{{ $movies->total() }} items</span>
    </div>
    <div class="table-wrap">
    <table class="table">
        <thead><tr><th><input type="checkbox" data-select-all aria-label="Select all"></th><th></th><th>Title</th><th>Type</th><th>Categories</th><th>Status</th><th class="num">Views</th><th>SEO</th><th></th></tr></thead>
        <tbody>
        @forelse($movies as $m)
            <tr>
                <td><input type="checkbox" name="ids[]" value="{{ $m->id }}" aria-label="Select {{ $m->title }}"></td>
                <td><img class="thumb" src="{{ $m->posterUrl() }}" alt="" loading="lazy" width="40" height="60"></td>
                <td><a href="{{ route('admin.movies.edit', $m) }}"><strong>{{ $m->title }}</strong></a> @if($m->year)<span class="muted">({{ $m->year }})</span>@endif
                    @if($m->is_featured)<span class="tag-sm">slider</span>@endif
                    @if($m->source_url)<span class="tag-sm" title="{{ $m->source_url }}">imported</span>@endif
                    @if(! $m->video_url && ! $m->episodes_count)<span class="tag-sm tag-warn">no video</span>@endif
                </td>
                <td>{{ \App\Models\Movie::TYPES[$m->type] ?? $m->type }}@if($m->episodes_count) <span class="muted">· {{ $m->episodes_count }} ep.</span>@endif</td>
                <td class="small">{{ $m->categories->pluck('name')->implode(', ') }}</td>
                <td>@if($m->is_published)<span class="status status-on">Published</span>@else<span class="status">Draft</span>@endif</td>
                <td class="num">{{ number_format($m->views) }}</td>
                <td>@if($m->seoAudit)<a href="{{ route('admin.seo.show', $m->seoAudit) }}">@include('admin.partials.score', ['score' => $m->seoAudit->score])</a>@else<span class="muted">–</span>@endif</td>
                <td class="actions">
                    @if($m->is_published)<a href="{{ $m->url() }}" target="_blank" rel="noopener" title="View">↗</a>@endif
                    <a href="{{ route('admin.movies.edit', $m) }}">Edit</a>
                </td>
            </tr>
        @empty
            <tr><td colspan="9" class="muted">Nothing here yet. <a href="{{ route('admin.movies.create') }}">Add your first title</a> or <a href="{{ route('admin.import.index') }}">import from a URL</a>.</td></tr>
        @endforelse
        </tbody>
    </table>
    </div>
</form>
{{ $movies->links('admin.partials.pagination') }}
@endsection
