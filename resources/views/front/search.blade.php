@extends('layouts.app')

@section('content')
<header class="page-head">
    <h1>{{ $q ? __('Search results for: :q', ['q' => $q]) : __('Search') }}</h1>
</header>

<form class="search-page-form" action="{{ route('search') }}" method="get" role="search">
    <input type="search" name="q" value="{{ $q }}" placeholder="{{ __('Search movies, series…') }}" maxlength="80" aria-label="{{ __('Search') }}" autofocus>
    <button class="btn btn-primary" type="submit">{{ __('Search') }}</button>
</form>

@if($movies === null)
    <div class="empty-state"><p>{{ __('Type the name of a movie, a series or an actor.') }}</p></div>
@elseif($movies->isEmpty())
    <div class="empty-state">
        <p>{{ __('No results found for “:q”.', ['q' => $q]) }}</p>
        <a class="btn btn-primary" href="{{ route('contact', ['type' => 'suggestion']) }}">{{ __('Suggest it to us') }}</a>
    </div>
@else
    <div class="grid">
        @foreach($movies as $movie)
            @include('partials.card', ['movie' => $movie])
        @endforeach
    </div>
    {{ $movies->links() }}
@endif
@endsection
