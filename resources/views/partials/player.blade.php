<div class="player" id="player">
    @if($video && $video->kind === 'iframe')
        <iframe src="{{ $video->url }}" title="{{ $title }}" loading="lazy"
                allow="autoplay; encrypted-media; picture-in-picture; fullscreen" allowfullscreen
                referrerpolicy="strict-origin-when-cross-origin"
                sandbox="allow-scripts allow-same-origin allow-presentation allow-popups-to-escape-sandbox"></iframe>
    @elseif($video && $video->kind === 'file')
        <video controls preload="metadata" playsinline @if($poster) poster="{{ $poster }}" @endif>
            <source src="{{ $video->url }}" type="{{ $video->mime }}">
        </video>
    @else
        <div class="player-empty">
            @if($poster)<img src="{{ $poster }}" alt="" aria-hidden="true">@endif
            <div>
                <p>{{ __('This video is not available yet.') }}</p>
                <a class="btn btn-primary btn-sm" href="{{ route('contact', ['type' => 'report']) }}">{{ __('Notify us') }}</a>
            </div>
        </div>
    @endif
</div>
