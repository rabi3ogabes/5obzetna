<header class="site-header" id="site-header">
    <div class="container header-inner">
        <button class="icon-btn menu-toggle" type="button" aria-label="{{ __('Menu') }}" aria-expanded="false" aria-controls="main-nav" data-menu-toggle>
            <svg viewBox="0 0 24 24" width="24" height="24" aria-hidden="true"><path fill="currentColor" d="M3 6h18v2H3zm0 5h18v2H3zm0 5h18v2H3z"/></svg>
        </button>

        <a href="{{ route('home') }}" class="logo" aria-label="{{ $settings['site_name'] }}">
            @if($settings['logo'])
                <img src="{{ \App\Models\Movie::mediaUrl($settings['logo']) }}" alt="{{ $settings['site_name'] }}" height="36">
            @else
                <span class="logo-mark" aria-hidden="true">▶</span><span class="logo-text">{{ $settings['site_name'] }}</span>
            @endif
        </a>

        <nav class="main-nav" id="main-nav" aria-label="{{ __('Main navigation') }}">
            <ul>
                <li><a href="{{ route('home') }}" @class(['active' => request()->routeIs('home')])>{{ __('Home') }}</a></li>
                @foreach($navCategories->take(5) as $cat)
                    <li><a href="{{ $cat->url() }}" @class(['active' => request()->is('category/'.$cat->slug)])>{{ $cat->name }}</a></li>
                @endforeach
                @if($navCategories->count() > 5)
                    <li class="has-dropdown">
                        <button type="button" class="nav-more" aria-expanded="false" data-dropdown>{{ __('More') }} ▾</button>
                        <ul class="dropdown">
                            @foreach($navCategories->slice(5) as $cat)
                                <li><a href="{{ $cat->url() }}">{{ $cat->name }}</a></li>
                            @endforeach
                        </ul>
                    </li>
                @endif
                <li><a href="{{ route('contact', ['type' => 'suggestion']) }}">{{ __('Suggest a movie') }}</a></li>
            </ul>
        </nav>

        <form class="search-box" action="{{ route('search') }}" method="get" role="search" data-search>
            <label class="sr-only" for="q">{{ __('Search') }}</label>
            <input id="q" type="search" name="q" value="{{ request('q') }}" placeholder="{{ __('Search movies, series…') }}" autocomplete="off" maxlength="80" data-suggest-url="{{ route('search.suggest') }}">
            <button type="submit" class="icon-btn" aria-label="{{ __('Search') }}">
                <svg viewBox="0 0 24 24" width="20" height="20" aria-hidden="true"><path fill="currentColor" d="M10 2a8 8 0 0 1 6.32 12.9l5.39 5.4-1.41 1.4-5.4-5.39A8 8 0 1 1 10 2m0 2a6 6 0 1 0 0 12 6 6 0 0 0 0-12"/></svg>
            </button>
            <div class="suggest" role="listbox" hidden></div>
        </form>
    </div>
</header>
