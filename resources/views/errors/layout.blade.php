<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}" dir="{{ app()->getLocale() === 'ar' ? 'rtl' : 'ltr' }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>@yield('code') – {{ \App\Models\Setting::get('site_name', config('app.name')) }}</title>
    <link rel="stylesheet" href="{{ asset('css/app.css') }}">
</head>
<body>
<main class="error-page">
    <p class="error-code">@yield('code')</p>
    <h1>@yield('title')</h1>
    <p class="muted">@yield('message')</p>
    <form class="search-page-form" action="{{ url('/search') }}" method="get" role="search">
        <input type="search" name="q" placeholder="{{ __('Search movies, series…') }}" aria-label="{{ __('Search') }}">
        <button class="btn btn-primary" type="submit">{{ __('Search') }}</button>
    </form>
    <a class="btn btn-ghost" href="{{ url('/') }}">{{ __('Back to home') }}</a>
</main>
</body>
</html>
