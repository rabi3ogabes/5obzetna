@if(count($seo->breadcrumbs))
<nav class="breadcrumbs" aria-label="{{ __('Breadcrumb') }}">
    <ol>
        <li><a href="{{ route('home') }}">{{ __('Home') }}</a></li>
        @foreach($seo->breadcrumbs as $crumb)
            <li>@if(!$loop->last && $crumb['url'])<a href="{{ $crumb['url'] }}">{{ $crumb['name'] }}</a>@else<span aria-current="page">{{ $crumb['name'] }}</span>@endif</li>
        @endforeach
    </ol>
</nav>
@endif
