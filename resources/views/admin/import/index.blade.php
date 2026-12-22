@extends('layouts.admin')
@section('title', 'Import from URL')

@section('content')
<div class="alert alert-info">
    The importer reads the <strong>public information</strong> of a movie/series page (title, story, poster, year, genres, cast) from any website and saves it as an
    <strong>unpublished draft</strong>. Video streams are never copied — add a video source you have the rights to use.
    The site's robots.txt is respected. Rewrite imported descriptions in your own words: copied text is duplicate content and ranks badly on Google.
</div>

<div class="grid-2">
    <form method="post" action="{{ route('admin.import.discover') }}" class="panel">
        @csrf
        <h2>1. Find links on a listing page <small>(optional)</small></h2>
        <p class="muted small">Paste a category or home page URL; the links to content pages on it will be listed so you can pick them.</p>
        <label>Listing page URL <input type="url" name="listing_url" value="{{ old('listing_url', $listingUrl) }}" placeholder="https://example.com/category/movies" required dir="ltr"></label>
        <button class="btn" type="submit">Scan page</button>
    </form>

    <form method="post" action="{{ route('admin.import.store') }}" class="panel" id="import-form">
        @csrf
        <h2>2. Import pages</h2>
        <label>Page URLs <small>one per line, max 50</small>
            <textarea name="urls" rows="6" dir="ltr" placeholder="https://example.com/movie/some-title">{{ old('urls') }}</textarea></label>
        <details>
            <summary>Assign categories (optional)</summary>
            <div class="check-list">
                @foreach($categories as $c)<label class="check"><input type="checkbox" name="categories[]" value="{{ $c->id }}"> {{ $c->name }}</label>@endforeach
            </div>
        </details>
        <button class="btn btn-primary" type="submit">Import as drafts</button>
    </form>
</div>

@if(count($links))
<div class="panel">
    <div class="panel-head"><h2>Links found on {{ \Illuminate\Support\Str::limit($listingUrl, 60) }}</h2>
        <label class="check"><input type="checkbox" data-select-all form="import-form"> Select all</label></div>
    <ul class="link-pick">
        @foreach($links as $l)
            <li><label class="check">
                <input type="checkbox" name="selected[]" value="{{ $l['url'] }}" form="import-form" @disabled($l['imported'])>
                <span>{{ $l['text'] }} <small class="muted" dir="ltr">{{ rawurldecode(parse_url($l['url'], PHP_URL_PATH)) }}</small> @if($l['imported'])<span class="tag-sm">already imported</span>@endif</span>
            </label></li>
        @endforeach
    </ul>
    <button class="btn btn-primary" type="submit" form="import-form">Import selected as drafts</button>
</div>
@endif

<div class="panel">
    <h2>Import history</h2>
    <table class="table">
        <thead><tr><th>When</th><th>URL</th><th>Result</th><th>Draft</th></tr></thead>
        <tbody>
        @forelse($logs as $log)
            <tr>
                <td class="small">{{ $log->created_at->diffForHumans() }}</td>
                <td class="truncate small" dir="ltr"><a href="{{ $log->url }}" target="_blank" rel="noopener nofollow">{{ rawurldecode($log->url) }}</a></td>
                <td><span class="tag-sm tag-{{ $log->status }}">{{ $log->status }}</span> <span class="small">{{ $log->message }}</span></td>
                <td>@if($log->movie)<a href="{{ route('admin.movies.edit', $log->movie) }}">Edit</a>@endif</td>
            </tr>
        @empty
            <tr><td colspan="4" class="muted">Nothing imported yet.</td></tr>
        @endforelse
        </tbody>
    </table>
    {{ $logs->links('admin.partials.pagination') }}
</div>
@endsection
