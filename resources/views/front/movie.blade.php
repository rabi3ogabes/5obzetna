@extends('layouts.app')
@section('main_class', 'watch')

@section('content')
@if($movie->hasArtwork())<div class="watch-backdrop" aria-hidden="true"><img src="{{ $movie->backdropUrl() }}" alt=""></div>@endif

<div class="container">
    @include('partials.breadcrumbs')

    <div class="watch-layout">
        <div class="watch-main">
            @php($trailer = $current ? null : $movie->trailer())
            @include('partials.player', ['video' => $video, 'title' => $current ? $movie->title.' - '.$current->label() : $movie->title, 'poster' => $current && $current->thumbnail ? $current->thumbnailUrl() : ($movie->hasArtwork() ? $movie->backdropUrl() : null), 'trailerLink' => $trailer ? '#trailer' : null])

            @if($current)
                <div class="episode-nav">
                    @if($prevEpisode)<a class="btn btn-ghost btn-sm" href="{{ $prevEpisode->url() }}" rel="prev">› {{ __('Previous episode') }}</a>@else<span></span>@endif
                    <a class="btn btn-ghost btn-sm" href="{{ $movie->url() }}">{{ __('All episodes') }}</a>
                    @if($nextEpisode)<a class="btn btn-primary btn-sm" href="{{ $nextEpisode->url() }}" rel="next">{{ __('Next episode') }} ‹</a>@else<span></span>@endif
                </div>
            @endif

            @if($trailer)
                <section class="trailer" id="trailer" aria-labelledby="trailer-title">
                    <h2 id="trailer-title" class="h3">{{ __('Trailer') }}</h2>
                    @include('partials.player', ['video' => $trailer, 'title' => __('Trailer').' - '.$movie->title, 'poster' => $movie->hasArtwork() ? $movie->backdropUrl() : null, 'playerId' => 'trailer-player'])
                </section>
            @endif

            <section class="details" id="details">
                <img class="details-poster" src="{{ $movie->posterUrl() }}" alt="{{ $movie->title }}" width="200" height="300">
                <div class="details-body">
                    <h1>{{ $current ? $movie->title.' - '.$current->label() : $movie->title }}</h1>
                    @if($movie->original_title && $movie->original_title !== $movie->title)<p class="muted original-title">{{ $movie->original_title }}</p>@endif
                    <ul class="meta-list">
                        @if($movie->rating)<li class="rating">★ {{ number_format($movie->rating, 1) }}/10</li>@endif
                        @if($movie->year)<li>{{ $movie->year }}</li>@endif
                        @if($movie->duration)<li>{{ $movie->duration }} {{ __('min') }}</li>@endif
                        @if($movie->quality)<li><span class="badge badge-quality">{{ $movie->quality }}</span></li>@endif
                        @if($movie->language)<li>{{ $movie->language }}</li>@endif
                        @if($movie->country)<li>{{ $movie->country }}</li>@endif
                    </ul>
                    @if($movie->categories->isNotEmpty())
                        <p class="tags">@foreach($movie->categories as $cat)<a class="tag" href="{{ $cat->url() }}">{{ $cat->name }}</a>@endforeach</p>
                    @endif

                    <h2 class="h3">{{ __('Story') }}</h2>
                    <div class="prose">
                        @if($current && $current->description)<p>{{ $current->description }}</p>@endif
                        {!! $movie->description ?: '<p>'.e($movie->summary(500)).'</p>' !!}
                    </div>

                    @if($movie->director || $movie->cast)
                        <dl class="credits">
                            @if($movie->director)<dt>{{ __('Director') }}</dt><dd>{{ $movie->director }}</dd>@endif
                            @if($movie->cast)<dt>{{ __('Cast') }}</dt><dd>{{ implode('، ', $movie->castList()) }}</dd>@endif
                        </dl>
                    @endif

                    <div class="share">
                        <span>{{ __('Share') }}:</span>
                        @php($shareUrl = urlencode($current ? $current->url() : $movie->url()))
                        <a href="https://www.facebook.com/sharer/sharer.php?u={{ $shareUrl }}" target="_blank" rel="noopener nofollow">Facebook</a>
                        <a href="https://wa.me/?text={{ $shareUrl }}" target="_blank" rel="noopener nofollow">WhatsApp</a>
                        <a href="https://t.me/share/url?url={{ $shareUrl }}" target="_blank" rel="noopener nofollow">Telegram</a>
                        <button type="button" class="link-btn" data-copy="{{ $current ? $current->url() : $movie->url() }}">{{ __('Copy link') }}</button>
                    </div>
                    <p class="report"><a href="{{ route('contact', ['type' => 'report']) }}">⚠ {{ __('Report a problem with this video') }}</a></p>
                </div>
            </section>
        </div>

        @if($episodes->isNotEmpty())
        <aside class="episodes" aria-labelledby="episodes-title">
            <h2 id="episodes-title" class="h3">{{ __('Episodes') }} <span class="muted">({{ $episodes->count() }})</span></h2>
            @foreach($episodes->groupBy('season') as $season => $list)
                @if($episodes->pluck('season')->unique()->count() > 1)<h3 class="season-title">{{ __('Season') }} {{ $season }}</h3>@endif
                <ol class="episode-list">
                    @foreach($list as $ep)
                        @php($ep->setRelation('movie', $movie))
                        <li><a href="{{ $ep->url() }}" @class(['active' => $current && $current->id === $ep->id]) @if($current && $current->id === $ep->id) aria-current="page" @endif>
                            <span class="ep-num">{{ $ep->number }}</span>
                            <span class="ep-title">{{ $ep->title ?: __('Episode').' '.$ep->number }}</span>
                            @if($ep->duration)<span class="ep-dur muted">{{ $ep->duration }}′</span>@endif
                        </a></li>
                    @endforeach
                </ol>
            @endforeach
        </aside>
        @endif
    </div>

    @if($related->isNotEmpty())
        @include('front.partials.row', ['title' => __('You may also like'), 'movies' => $related, 'link' => null])
    @endif
</div>
@endsection
