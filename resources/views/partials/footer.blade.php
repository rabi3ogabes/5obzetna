<footer class="site-footer">
    <div class="container footer-grid">
        <div class="footer-about">
            <a href="{{ route('home') }}" class="logo"><span class="logo-mark" aria-hidden="true">▶</span><span class="logo-text">{{ $settings['site_name'] }}</span></a>
            <p>{{ $settings['footer_text'] ?: $settings['site_description'] }}</p>
            <div class="socials">
                @foreach(['facebook_url' => 'Facebook', 'instagram_url' => 'Instagram', 'youtube_url' => 'YouTube', 'tiktok_url' => 'TikTok', 'x_url' => 'X'] as $key => $label)
                    @if($settings[$key])<a href="{{ $settings[$key] }}" rel="noopener me" target="_blank">{{ $label }}</a>@endif
                @endforeach
            </div>
        </div>

        <nav aria-label="{{ __('Categories') }}">
            <h2 class="footer-title">{{ __('Categories') }}</h2>
            <ul>
                @foreach($navCategories->take(8) as $cat)
                    <li><a href="{{ $cat->url() }}">{{ $cat->name }}</a></li>
                @endforeach
            </ul>
        </nav>

        <nav aria-label="{{ __('Information') }}">
            <h2 class="footer-title">{{ __('Information') }}</h2>
            <ul>
                @foreach($footerPages as $p)
                    <li><a href="{{ $p->url() }}">{{ $p->title }}</a></li>
                @endforeach
                <li><a href="{{ route('contact') }}">{{ __('Contact us') }}</a></li>
                <li><a href="{{ route('contact', ['type' => 'suggestion']) }}">{{ __('Suggestions') }}</a></li>
            </ul>
        </nav>

        <div>
            <h2 class="footer-title">{{ __('Get new releases first') }}</h2>
            @include('partials.subscribe-form', ['source' => 'footer'])
        </div>
    </div>
    <div class="container footer-bottom">
        <p>© {{ date('Y') }} {{ $settings['site_name'] }}. {{ __('All rights reserved.') }}</p>
        <p><a href="{{ route('sitemap.index') }}">Sitemap</a> · <a href="{{ route('feed') }}">RSS</a></p>
    </div>
</footer>
