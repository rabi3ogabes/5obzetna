<section class="row-section">
    <div class="row-head">
        <h2 class="row-title">{{ $title }}</h2>
        @if($link)<a class="row-more" href="{{ $link }}">{{ __('View all') }} ‹</a>@endif
    </div>
    <div class="row-scroller" data-scroller>
        <button type="button" class="scroll-btn scroll-prev" aria-label="{{ __('Previous') }}" data-scroll="-1">‹</button>
        <div class="row-track">
            @foreach($movies as $movie)
                @include('partials.card', ['movie' => $movie])
            @endforeach
        </div>
        <button type="button" class="scroll-btn scroll-next" aria-label="{{ __('Next') }}" data-scroll="1">›</button>
    </div>
</section>
