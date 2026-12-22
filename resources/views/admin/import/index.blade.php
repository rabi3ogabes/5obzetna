@extends('layouts.admin')
@section('title', 'Import from URL')

@section('content')
<div class="alert alert-info">
    The importer reads the <strong>public facts</strong> of film and series pages on other websites and saves them as <strong>unpublished drafts</strong>.
    Video streams are never copied — add a video you have the rights to use, such as the channel's official YouTube upload. The site's robots.txt is respected.
</div>

<form method="post" action="{{ route('admin.import.sitemap') }}" class="panel">
    @csrf
    <h2>Import a whole catalogue <small>from the site's sitemap</small></h2>
    <p class="muted small">Type a site's address: its sitemap is read and every film and series page it lists is shown, so you can tick the ones to import.
        Only the facts are taken (title, year, type, genres, director, cast, running time). Claude writes new Arabic text from those facts and the AI image provider draws a new poster — nothing of the source's text or images is reused.</p>
    <div class="inline-form">
        <input type="url" name="site_url" value="{{ old('site_url', $catalogUrl) }}" placeholder="https://example.com" required dir="ltr" aria-label="Site address">
        <button class="btn" type="submit">Find titles</button>
    </div>
</form>

@if($pending)
<div class="panel catalog-status">
    <p><strong>{{ $pending }}</strong> title(s) are waiting or being imported in the background. Refresh this page to follow the progress below.</p>
    <form method="post" action="{{ route('admin.import.cancel') }}">@csrf<button class="btn btn-sm" type="submit">Cancel the ones not started</button></form>
</div>
@endif

@if($catalog && (count($catalog['movie']) || count($catalog['series'])))
<form method="post" action="{{ route('admin.import.queue') }}" class="panel">
    @csrf
    <div class="panel-head"><h2>Titles found on {{ parse_url($catalogUrl, PHP_URL_HOST) }}</h2><span class="muted small" data-count-selected>0 ticked</span></div>
    <div class="grid-2">
        @foreach(['movie' => 'Films', 'series' => 'Series'] as $type => $heading)
            <div>
                <div class="panel-head"><h3>{{ $heading }} <small class="muted">({{ count($catalog[$type]) }})</small></h3>
                    @if(count($catalog[$type]))<label class="check small"><input type="checkbox" data-select-all data-group="{{ $type }}"> Select all</label>@endif</div>
                <ul class="link-pick">
                    @forelse($catalog[$type] as $item)
                        <li><label class="check">
                            <input type="checkbox" name="catalog[]" value="{{ $item['url'] }}" data-group="{{ $type }}" @disabled($item['imported'])>
                            <span dir="auto">{{ $item['label'] }} @if($item['imported'])<span class="tag-sm">already imported</span>@endif</span>
                        </label></li>
                    @empty
                        <li class="muted small">None found.</li>
                    @endforelse
                </ul>
            </div>
        @endforeach
    </div>

    <fieldset class="catalog-options">
        <legend>For each title</legend>
        <label class="check"><input type="checkbox" name="ai_text" value="1" @checked($aiReady['text']) @disabled(! $aiReady['text'])>
            Write original Arabic text with Claude <small class="muted">(description, excerpt and SEO fields)</small>
            @unless($aiReady['text'])<small class="key-state">— add your Claude key in <a href="{{ route('admin.ai.edit') }}">AI content</a></small>@endunless</label>
        <label class="check"><input type="checkbox" name="ai_image" value="1" @checked($aiReady['image']) @disabled(! $aiReady['image'])>
            Generate a new poster with AI
            @unless($aiReady['image'])<small class="key-state">— add your image provider key in <a href="{{ route('admin.ai.edit') }}">AI content</a></small>@endunless</label>
        <details>
            <summary>Also add every title to categories (optional)</summary>
            <div class="check-list">
                @foreach($categories as $c)<label class="check"><input type="checkbox" name="categories[]" value="{{ $c->id }}"> {{ $c->name }}</label>@endforeach
            </div>
        </details>
        <p class="small muted">Each title costs one Claude request and one image on your own AI accounts. Titles are imported one at a time in the background
            (about a minute each with AI) and stay <strong>unpublished drafts</strong> until you review and publish them. Up to 300 titles per batch.</p>
    </fieldset>
    <button class="btn btn-primary" type="submit">Import ticked titles as drafts</button>
</form>
@endif

<div class="grid-2">
    <form method="post" action="{{ route('admin.import.discover') }}" class="panel">
        @csrf
        <h2>Or: find links on one listing page</h2>
        <p class="muted small">Paste a category or home page URL; the links to content pages on it will be listed so you can pick them.</p>
        <label>Listing page URL <input type="url" name="listing_url" value="{{ old('listing_url', $listingUrl) }}" placeholder="https://example.com/category/movies" required dir="ltr"></label>
        <button class="btn" type="submit">Scan page</button>
    </form>

    <form method="post" action="{{ route('admin.import.store') }}" class="panel" id="import-form">
        @csrf
        <h2>Or: import single pages</h2>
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
