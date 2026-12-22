@extends('layouts.admin')
@section('title', $movie->exists ? 'Edit: '.$movie->title : 'Add movie / series')
@section('actions')
    @if($movie->exists && $movie->is_published)<a class="btn" href="{{ $movie->url() }}" target="_blank" rel="noopener">↗ View</a>@endif
@endsection

@section('content')
@if($movie->source_url)
    <div class="alert alert-info">Imported from <a href="{{ $movie->source_url }}" target="_blank" rel="noopener nofollow">{{ \Illuminate\Support\Str::limit($movie->source_url, 80) }}</a>.
        Rewrite the description in your own words (duplicate text ranks poorly) and only add a video source you have the rights to use.</div>
@endif

<form method="post" enctype="multipart/form-data" action="{{ $movie->exists ? route('admin.movies.update', $movie) : route('admin.movies.store') }}" class="form-layout">
    @csrf
    @if($movie->exists) @method('PUT') @endif

    <div class="form-main">
        @include('admin.partials.ai-panel', ['target' => 'movie', 'images' => true])

        <fieldset class="panel">
            <legend>Main information</legend>
            <div class="row-2">
                <label>Type
                    <select name="type">@foreach(\App\Models\Movie::TYPES as $k => $v)<option value="{{ $k }}" @selected(old('type', $movie->type) === $k)>{{ $v }}</option>@endforeach</select>
                </label>
                <label>Quality
                    <select name="quality"><option value="">—</option>@foreach(\App\Models\Movie::QUALITIES as $q)<option @selected(old('quality', $movie->quality) === $q)>{{ $q }}</option>@endforeach</select>
                </label>
            </div>
            <label>Title * <input name="title" value="{{ old('title', $movie->title) }}" required maxlength="250" data-serp-source="title-fallback"></label>
            <div class="row-2">
                <label>Original title <input name="original_title" value="{{ old('original_title', $movie->original_title) }}" maxlength="250"></label>
                <label>URL slug <small>auto from title if empty</small><input name="slug" value="{{ old('slug', $movie->slug) }}" maxlength="120" dir="auto"></label>
            </div>
            <label>Short summary <small>used on cards and as default meta description</small>
                <textarea name="excerpt" rows="2" maxlength="500" data-serp-source="desc-fallback">{{ old('excerpt', $movie->excerpt) }}</textarea></label>
            <label>Full description / story <small>HTML allowed (p, h2, h3, strong, ul, a…). Aim for 150+ unique words.</small>
                <textarea name="description" rows="10" maxlength="20000" dir="auto">{{ old('description', $movie->description) }}</textarea></label>
        </fieldset>

        <fieldset class="panel">
            <legend>Video</legend>
            <label>Video source URL
                <small>YouTube / Vimeo / Dailymotion link, a direct https .mp4 / .m3u8 file, or an embed URL from an allowed host (Settings). For series, add a source per episode below.</small>
                <input name="video_url" value="{{ old('video_url', $movie->video_url) }}" maxlength="1000" dir="ltr" placeholder="https://">
            </label>
            <label>Trailer URL <input name="trailer_url" value="{{ old('trailer_url', $movie->trailer_url) }}" maxlength="500" dir="ltr" placeholder="https://www.youtube.com/watch?v=…"></label>
        </fieldset>

        <fieldset class="panel">
            <legend>Details</legend>
            <div class="row-3">
                <label>Year <input type="number" name="year" value="{{ old('year', $movie->year) }}" min="1900" max="{{ date('Y') + 3 }}"></label>
                <label>Duration (min) <input type="number" name="duration" value="{{ old('duration', $movie->duration) }}" min="1" max="1000"></label>
                <label>Rating /10 <input type="number" step="0.1" name="rating" value="{{ old('rating', $movie->rating) }}" min="0" max="10"></label>
            </div>
            <div class="row-3">
                <label>Language <input name="language" value="{{ old('language', $movie->language) }}" maxlength="50"></label>
                <label>Country <input name="country" value="{{ old('country', $movie->country) }}" maxlength="80"></label>
                <label>Director <input name="director" value="{{ old('director', $movie->director) }}" maxlength="250"></label>
            </div>
            <label>Cast <small>comma separated</small><input name="cast" value="{{ old('cast', $movie->cast) }}" maxlength="1000"></label>
        </fieldset>

        @include('admin.partials.seo-fields', ['model' => $movie, 'previewUrl' => url('/watch').'/'.($movie->slug ?: '…')])

        @if($movie->exists && $movie->isEpisodic())
        <div class="panel">
            <div class="panel-head"><h2>Episodes ({{ $movie->episodes->count() }})</h2><a class="btn btn-primary btn-sm" href="{{ route('admin.movies.episodes.create', $movie) }}">+ Add episode</a></div>
            <table class="table">
                <thead><tr><th>S</th><th>#</th><th>Title</th><th>Video</th><th>Status</th><th class="num">Views</th><th></th></tr></thead>
                <tbody>
                @forelse($movie->episodes as $ep)
                    <tr><td>{{ $ep->season }}</td><td>{{ $ep->number }}</td><td>{{ $ep->title ?: '—' }}</td><td>{{ $ep->video_url ? '✔' : '✕' }}</td>
                        <td>{{ $ep->is_published ? 'Published' : 'Hidden' }}</td><td class="num">{{ $ep->views }}</td>
                        <td class="actions"><a href="{{ route('admin.movies.episodes.edit', [$movie, $ep]) }}">Edit</a></td></tr>
                @empty
                    <tr><td colspan="7" class="muted">No episodes yet.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        @endif
    </div>

    <aside class="form-side">
        <div class="panel sticky">
            <label class="switch"><input type="checkbox" name="is_published" value="1" @checked(old('is_published', $movie->is_published))> Published</label>
            <label class="switch"><input type="checkbox" name="is_featured" value="1" @checked(old('is_featured', $movie->is_featured))> Show in home slider</label>
            <label>Publish date <small>future date = scheduled</small>
                <input type="datetime-local" name="published_at" value="{{ old('published_at', $movie->published_at?->format('Y-m-d\TH:i')) }}"></label>
            <button class="btn btn-primary btn-block" type="submit">Save</button>
        </div>

        <div class="panel">
            <h3>Categories</h3>
            <div class="check-list">
                @php($selected = old('categories', $movie->exists ? $movie->categories->pluck('id')->all() : []))
                @foreach($categories as $c)
                    <label class="check"><input type="checkbox" name="categories[]" value="{{ $c->id }}" @checked(in_array($c->id, $selected))> {{ $c->name }}</label>
                @endforeach
            </div>
        </div>

        <div class="panel">
            <h3>Poster <small>2:3, e.g. 600×900</small></h3>
            @if($movie->poster)<img class="preview" src="{{ $movie->posterUrl() }}" alt=""><label class="check"><input type="checkbox" name="remove_poster" value="1"> Remove</label>@endif
            @include('admin.partials.ai-image-slot', ['field' => 'poster'])
            <input type="file" name="poster" accept="image/jpeg,image/png,image/webp">
            <h3>Backdrop <small>16:9, e.g. 1920×1080</small></h3>
            @if($movie->backdrop)<img class="preview" src="{{ $movie->backdropUrl() }}" alt=""><label class="check"><input type="checkbox" name="remove_backdrop" value="1"> Remove</label>@endif
            @include('admin.partials.ai-image-slot', ['field' => 'backdrop'])
            <input type="file" name="backdrop" accept="image/jpeg,image/png,image/webp">
        </div>
    </aside>
</form>

@if($movie->exists)
<form method="post" action="{{ route('admin.movies.destroy', $movie) }}" class="danger-zone">
    @csrf @method('DELETE')
    <button class="btn btn-danger" type="submit" data-confirm="Delete “{{ $movie->title }}” permanently?">Delete this title</button>
</form>
@endif
@endsection
