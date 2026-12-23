@extends('layouts.admin')
@section('title', 'Import from URL')

@section('content')
<div class="alert alert-info">
    The importer reads the <strong>public facts</strong> of film and series pages on other websites and saves them as <strong>unpublished drafts</strong>.
    Video streams are never copied — add a video you have the rights to use, such as the channel's official YouTube upload. The site's robots.txt is respected.
</div>

@if($crawl)
@php($p = $crawl->progress())
<div class="panel crawl-status" data-crawl-status="{{ route('admin.import.crawl.status', $crawl) }}" @if($crawl->isRunning() && ! $p['stalled']) data-crawl-live @endif>
    <div class="panel-head">
        <h2>Crawl of {{ $crawl->host }} <span class="tag-sm tag-{{ $crawl->status }}" data-field="status">{{ $crawl->status }}</span></h2>
        <div class="crawl-actions">
            @if($crawl->isRunning())
                @if($p['stalled'])
                    <form method="post" action="{{ route('admin.import.crawl.resume', $crawl) }}">@csrf<button class="btn btn-sm btn-primary" type="submit">Resume</button></form>
                @endif
                <form method="post" action="{{ route('admin.import.crawl.stop', $crawl) }}">@csrf<button class="btn btn-sm" type="submit">Stop crawling</button></form>
            @endif
        </div>
    </div>
    <progress max="{{ $p['max_pages'] }}" value="{{ min($p['visited'], $p['max_pages']) }}" data-field="bar"></progress>
    <dl class="crawl-stats">
        <div><dt>Pages visited</dt><dd><span data-field="visited">{{ number_format($p['visited']) }}</span> / {{ number_format($p['max_pages']) }}</dd></div>
        <div><dt>Links waiting</dt><dd data-field="waiting">{{ number_format($p['waiting']) }}</dd></div>
        <div><dt>Films &amp; series found</dt><dd data-field="titles">{{ number_format($p['titles']) }}</dd></div>
        <div><dt>Drafts still importing</dt><dd data-field="pending_imports">{{ number_format($pending) }}</dd></div>
    </dl>
    <p class="small muted" data-field="message">{{ $p['message'] }}</p>
    @if($p['stalled'])<p class="small key-state">No progress for 10 minutes — the background worker was probably restarted. Press Resume to continue.</p>@endif
    <p class="small muted">Up to {{ $crawl->max_depth }} clicks from <span dir="ltr">{{ $crawl->start_url }}</span>. Started {{ $crawl->created_at->diffForHumans() }}.
        @if($pending)<form method="post" action="{{ route('admin.import.cancel') }}" class="inline">@csrf<button class="btn-link small" type="submit">Cancel the {{ $pending }} drafts not yet imported</button></form>@endif</p>
</div>
@endif

@if($drafts['no_text'] || $drafts['no_poster'] || $drafts['writing'])
<form method="post" action="{{ route('admin.import.ai-fill') }}" class="panel">
    @csrf
    <h2>Write the drafts with AI <small>original text and a new poster for each unpublished draft</small></h2>
    <div class="stats">
        <div class="stat"><span class="stat-label">Drafts without text</span><span class="stat-value">{{ number_format($drafts['no_text']) }}</span></div>
        <div class="stat"><span class="stat-label">Drafts without a poster</span><span class="stat-value">{{ number_format($drafts['no_poster']) }}</span></div>
        <div class="stat"><span class="stat-label">Being written now</span><span class="stat-value">{{ number_format($drafts['writing']) }}</span></div>
    </div>
    <label class="check"><input type="checkbox" name="ai_text" value="1" @checked($aiReady['text']) @disabled(! $aiReady['text'])>
        Description, summary and SEO fields, written by Claude from the facts only
        @unless($aiReady['text'])<small class="key-state">— add your Claude key in <a href="{{ route('admin.ai.edit') }}">AI content</a></small>@endunless</label>
    <label class="check"><input type="checkbox" name="ai_image" value="1" @checked($aiReady['image']) @disabled(! $aiReady['image'])>
        A new poster drawn by the image provider
        @unless($aiReady['image'])<small class="key-state">— add your image provider key in <a href="{{ route('admin.ai.edit') }}">AI content</a></small>@endunless</label>
    <label>How many drafts
        <select name="limit">
            <option value="5">5 — try it first</option>
            <option value="25">25</option>
            <option value="100">100</option>
            <option value="2000">All of them</option>
        </select></label>
    <p class="small muted">Each draft costs one Claude request and one image on your accounts. Drafts that already have text or a poster are skipped, and nothing is published: review each draft before you publish it.</p>
    <button class="btn btn-primary" type="submit" @disabled(! $aiReady['text'] && ! $aiReady['image'])>Write with AI</button>
</form>
@endif

<form method="post" action="{{ route('admin.import.crawl') }}" class="panel">
    @csrf
    <h2>Crawl a website <small>find and import every film and series page</small></h2>
    <p class="muted small">Type a site's address. The crawler reads its sitemap, opens the start page and follows every link on the same site — links, sub-links and sub-sub-links — up to the depth you choose.
        Each page about a film or a series is saved as an <strong>unpublished draft</strong> with its facts (title, year, type, genres, director, cast, running time), ready for you to work on its content.
        Episode, season, category and other pages are visited for their links but not imported. One page is read per second and robots.txt is obeyed.</p>
    <div class="inline-form">
        <input type="url" name="site_url" value="{{ old('site_url', $crawl?->start_url) }}" placeholder="https://example.com" required dir="ltr" aria-label="Site address">
        <button class="btn btn-primary" type="submit" @disabled($crawl?->isRunning())>Start crawling</button>
    </div>
    <div class="row-2">
        <div>
            <label for="max_depth">How deep to follow links</label>
            <select name="max_depth" id="max_depth">
                @foreach([1 => '1 — the start page\'s links', 2 => '2 — links and sub-links', 3 => '3 — sub-sub-links (recommended)', 4 => '4', 5 => '5 — very deep'] as $d => $label)
                    <option value="{{ $d }}" @selected((int) old('max_depth', 3) === $d)>{{ $label }}</option>
                @endforeach
            </select>
        </div>
        <div>
            <label for="max_pages">Most pages to visit</label>
            <input type="number" name="max_pages" id="max_pages" min="20" max="10000" step="10" value="{{ old('max_pages', 2000) }}">
            <small class="muted">At one page a second, 2,000 pages take about 35 minutes.</small>
        </div>
    </div>
    <details class="catalog-options">
        <summary>Categories and AI options for the imported drafts</summary>
        <label class="check"><input type="checkbox" name="ai_text" value="1" @checked(old('ai_text')) @disabled(! $aiReady['text'])>
            Write original Arabic text with Claude <small class="muted">(description, excerpt and SEO fields — one Claude request per title)</small>
            @unless($aiReady['text'])<small class="key-state">— add your Claude key in <a href="{{ route('admin.ai.edit') }}">AI content</a></small>@endunless</label>
        <label class="check"><input type="checkbox" name="ai_image" value="1" @checked(old('ai_image')) @disabled(! $aiReady['image'])>
            Generate a new poster with AI <small class="muted">(one image per title)</small>
            @unless($aiReady['image'])<small class="key-state">— add your image provider key in <a href="{{ route('admin.ai.edit') }}">AI content</a></small>@endunless</label>
        <p class="small muted">Leave both unticked to bring in the facts only and work on each page's content yourself (the AI buttons on each movie's form still work).</p>
        <div class="row-2">
            @foreach(['movie_category' => 'Put films into', 'series_category' => 'Put series into'] as $field => $label)
                <div>
                    <label for="{{ $field }}">{{ $label }}</label>
                    <select name="{{ $field }}" id="{{ $field }}">
                        <option value="">— no category —</option>
                        @foreach($categories as $c)<option value="{{ $c->id }}" @selected((int) old($field) === $c->id)>{{ $c->name }}</option>@endforeach
                    </select>
                </div>
            @endforeach
        </div>
        <p class="small muted">A title whose genre matches one of your categories by name is also added to it.</p>
    </details>
    @if($crawl?->isRunning())<p class="small key-state">A crawl is running. Stop it before starting another.</p>@endif
</form>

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
