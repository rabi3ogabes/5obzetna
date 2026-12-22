@extends('layouts.app')
@section('main_class', 'home')

@section('content')
<h1 class="sr-only">{{ $settings['site_name'] }} – {{ $settings['site_tagline'] }}</h1>

@if($featured->isNotEmpty())
<section class="hero" aria-label="{{ __('Featured') }}" data-slider>
    @foreach($featured as $i => $movie)
        <div class="hero-slide @if($i === 0) is-active @endif" data-slide @if($i > 0) aria-hidden="true" @endif>
            @if($movie->hasArtwork())
                <img class="hero-bg" src="{{ $movie->backdropUrl() }}" alt="" @if($i === 0) fetchpriority="high" @else loading="lazy" @endif>
            @else
                <div class="hero-bg hero-bg-fallback" aria-hidden="true"></div>
            @endif
            <div class="hero-shade"></div>
            <div class="container hero-content">
                <div class="hero-tags">
                    @if($movie->quality)<span class="badge badge-quality">{{ $movie->quality }}</span>@endif
                    @if($movie->year)<span class="badge">{{ $movie->year }}</span>@endif
                    @if($movie->rating)<span class="badge badge-rating">★ {{ number_format($movie->rating, 1) }}</span>@endif
                    @foreach($movie->categories->take(2) as $c)<span class="badge">{{ $c->name }}</span>@endforeach
                </div>
                <h2 class="hero-title">{{ $movie->title }}</h2>
                <p class="hero-text">{{ $movie->summary(200) }}</p>
                <div class="hero-actions">
                    <a href="{{ $movie->url() }}" class="btn btn-primary btn-lg">▶ {{ __('Watch now') }}</a>
                    <a href="{{ $movie->url() }}#details" class="btn btn-ghost btn-lg">{{ __('Details') }}</a>
                </div>
            </div>
        </div>
    @endforeach
    @if($featured->count() > 1)
    <div class="hero-dots" role="tablist">
        @foreach($featured as $i => $movie)
            <button type="button" @class(['dot', 'is-active' => $i === 0]) data-dot="{{ $i }}" aria-label="{{ $movie->title }}"></button>
        @endforeach
    </div>
    @endif
</section>
@endif

<div class="container">
    @if($latest->isNotEmpty())
        @include('front.partials.row', ['title' => __('Latest additions'), 'movies' => $latest, 'link' => null])
    @endif

    @if($popular->isNotEmpty())
        @include('front.partials.row', ['title' => __('Most watched'), 'movies' => $popular, 'link' => null])
    @endif

    @foreach($rows as $row)
        @include('front.partials.row', ['title' => $row['category']->name, 'movies' => $row['movies'], 'link' => $row['category']->url()])
    @endforeach

    @if($latest->isEmpty())
        <div class="empty-state">
            <p>{{ __('No content yet. Add movies from the admin panel.') }}</p>
        </div>
    @endif

    <section class="seo-text">
        <h2>{{ $settings['site_tagline'] }}</h2>
        <p>{{ $settings['site_description'] }}</p>
    </section>
</div>
@endsection
