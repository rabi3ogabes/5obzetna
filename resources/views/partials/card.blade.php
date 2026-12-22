<article class="card">
    <a href="{{ $movie->url() }}" class="card-link" title="{{ $movie->title }}">
        <div class="card-poster">
            <img src="{{ $movie->posterUrl() }}" alt="{{ $movie->title }}" loading="lazy" decoding="async" width="300" height="450">
            <div class="card-badges">
                @if($movie->quality)<span class="badge badge-quality">{{ $movie->quality }}</span>@endif
                @if($movie->isEpisodic())<span class="badge badge-type">{{ __($movie::TYPES[$movie->type]) }}</span>@endif
            </div>
            @if($movie->rating)<span class="badge badge-rating">★ {{ number_format($movie->rating, 1) }}</span>@endif
            <span class="card-play" aria-hidden="true"><svg viewBox="0 0 24 24" width="28" height="28"><path fill="currentColor" d="M8 5v14l11-7z"/></svg></span>
        </div>
        <div class="card-body">
            <h3 class="card-title">{{ $movie->title }}</h3>
            <p class="card-meta">
                @if($movie->year)<span>{{ $movie->year }}</span>@endif
                @if($movie->relationLoaded('categories') && $movie->categories->first())<span>{{ $movie->categories->first()->name }}</span>@endif
            </p>
        </div>
    </a>
</article>
