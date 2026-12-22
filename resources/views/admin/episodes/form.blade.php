@extends('layouts.admin')
@section('title', ($episode->exists ? 'Edit episode' : 'Add episode').' – '.$movie->title)

@section('content')
<p><a href="{{ route('admin.movies.edit', $movie) }}">← Back to {{ $movie->title }}</a></p>
<form method="post" enctype="multipart/form-data" class="panel narrow-form" action="{{ $episode->exists ? route('admin.movies.episodes.update', [$movie, $episode]) : route('admin.movies.episodes.store', $movie) }}">
    @csrf
    @if($episode->exists) @method('PUT') @endif
    <div class="row-3">
        <label>Season <input type="number" name="season" value="{{ old('season', $episode->season) }}" min="1" required></label>
        <label>Episode number <input type="number" name="number" value="{{ old('number', $episode->number) }}" min="0" required></label>
        <label>Duration (min) <input type="number" name="duration" value="{{ old('duration', $episode->duration) }}" min="1"></label>
    </div>
    <label>Title <input name="title" value="{{ old('title', $episode->title) }}" maxlength="200"></label>
    <label>Video source URL <input name="video_url" value="{{ old('video_url', $episode->video_url) }}" dir="ltr" maxlength="1000" placeholder="https://"></label>
    <label>Description <textarea name="description" rows="4" maxlength="5000">{{ old('description', $episode->description) }}</textarea></label>
    <div class="row-2">
        <label>Aired on <input type="date" name="aired_at" value="{{ old('aired_at', $episode->aired_at?->format('Y-m-d')) }}"></label>
        <label>Thumbnail <input type="file" name="thumbnail" accept="image/jpeg,image/png,image/webp"></label>
    </div>
    <label class="switch"><input type="checkbox" name="is_published" value="1" @checked(old('is_published', $episode->is_published))> Published</label>
    <button class="btn btn-primary" type="submit">Save episode</button>
</form>
@if($episode->exists)
<form method="post" action="{{ route('admin.movies.episodes.destroy', [$movie, $episode]) }}" class="danger-zone">
    @csrf @method('DELETE')
    <button class="btn btn-danger" type="submit" data-confirm="Delete this episode?">Delete episode</button>
</form>
@endif
@endsection
