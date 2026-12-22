@php($rtl = in_array(app()->getLocale(), ['ar', 'he', 'fa', 'ur']))
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" dir="{{ $rtl ? 'rtl' : 'ltr' }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#0b0d12">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    @include('partials.seo')
    <link rel="preload" href="{{ asset('fonts/tajawal-400.woff2') }}" as="font" type="font/woff2" crossorigin>
    <link rel="stylesheet" href="{{ asset('css/app.css') }}?v={{ filemtime(public_path('css/app.css')) }}">
    <link rel="icon" href="{{ asset('favicon.svg') }}" type="image/svg+xml">
    <link rel="alternate" type="application/rss+xml" title="{{ $settings['site_name'] }}" href="{{ route('feed') }}">
    @if($settings['google_analytics_id'])
        <script async src="https://www.googletagmanager.com/gtag/js?id={{ $settings['google_analytics_id'] }}"></script>
        <script nonce="{{ $cspNonce }}">window.dataLayer=window.dataLayer||[];function gtag(){dataLayer.push(arguments);}gtag('js',new Date());gtag('consent','default',{analytics_storage:localStorage.getItem('cookie-consent')==='yes'?'granted':'denied'});gtag('config',@json($settings['google_analytics_id']),{anonymize_ip:true});</script>
    @endif
</head>
<body>
<a class="skip-link" href="#main">{{ __('Skip to content') }}</a>
@include('partials.header')

@if(session('success'))
    <div class="toast toast-success" role="status" data-autohide>{{ session('success') }}</div>
@endif

<main id="main" class="@yield('main_class', 'container')">
    @yield('content')
</main>

@include('partials.footer')

@if($settings['subscribe_popup'] === '1' && ! request()->cookie('subscribed'))
    @include('partials.subscribe-modal')
@endif

<div class="cookie-bar" id="cookie-bar" hidden>
    <p>{{ __('We use cookies to improve your experience and measure audience.') }}
        <a href="{{ route('page.show', 'cookies-policy') }}">{{ __('Learn more') }}</a></p>
    <div class="cookie-actions">
        <button type="button" class="btn btn-ghost btn-sm" data-consent="no">{{ __('Decline') }}</button>
        <button type="button" class="btn btn-primary btn-sm" data-consent="yes">{{ __('Accept') }}</button>
    </div>
</div>

<script src="{{ asset('js/app.js') }}?v={{ filemtime(public_path('js/app.js')) }}" defer></script>
</body>
</html>
