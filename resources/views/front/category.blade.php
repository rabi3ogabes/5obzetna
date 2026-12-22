@extends('layouts.app')

@section('content')
@include('partials.breadcrumbs')
<header class="page-head">
    <h1>{{ $category->name }}</h1>
    @if($category->description)<p class="page-lead">{{ $category->description }}</p>@endif
</header>

<div class="toolbar">
    <p class="muted">{{ trans_choice(':count title|:count titles', $movies->total(), ['count' => $movies->total()]) }}</p>
    <nav class="sort-tabs" aria-label="{{ __('Sort by') }}">
        @foreach($sorts as $key => $label)
            <a href="{{ $key === 'latest' ? $category->url() : $category->url().'?sort='.$key }}" @class(['active' => $sort === $key]) rel="nofollow">{{ __($label) }}</a>
        @endforeach
    </nav>
</div>

@if($movies->isEmpty())
    <div class="empty-state"><p>{{ __('No titles in this category yet.') }}</p></div>
@else
    <div class="grid">
        @foreach($movies as $movie)
            @include('partials.card', ['movie' => $movie])
        @endforeach
    </div>
    {{ $movies->links() }}
@endif
@endsection
