<!DOCTYPE html>
<html lang="en" dir="ltr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <link rel="icon" href="{{ asset('favicon.svg') }}" type="image/svg+xml">
    <title>@yield('title', 'Dashboard') · {{ $settings['site_name'] }} Admin</title>
    <link rel="stylesheet" href="{{ asset('css/admin.css') }}?v={{ filemtime(public_path('css/admin.css')) }}">
</head>
<body class="admin">
<aside class="sidebar" id="sidebar">
    <a class="brand" href="{{ route('admin.dashboard') }}"><span>▶</span> {{ $settings['site_name'] }}</a>
    <nav>
        @php($nav = [
            ['admin.dashboard', 'Dashboard', '◧'],
            ['admin.analytics', 'Visitors', '📈'],
            ['admin.movies.index', 'Movies & series', '🎬'],
            ['admin.categories.index', 'Categories', '🗂'],
            ['admin.pages.index', 'Pages', '📄'],
            ['admin.import.index', 'Import from URL', '⤓'],
            ['admin.seo.index', 'SEO checklist', '✔'],
            ['admin.messages.index', 'Messages', '✉'],
            ['admin.subscribers.index', 'Subscribers', '👥'],
            ['admin.campaigns.index', 'Send updates', '📣'],
            ['admin.ai.edit', 'AI content', '✨'],
            ['admin.email.edit', 'Email', '📧'],
            ['admin.settings.edit', 'Settings', '⚙'],
        ])
        @foreach($nav as [$route, $label, $icon])
            <a href="{{ route($route) }}" @class(['active' => request()->routeIs(str_ends_with($route, '.index') ? \Illuminate\Support\Str::beforeLast($route, '.').'.*' : $route)])>
                <span class="ico" aria-hidden="true">{{ $icon }}</span>{{ $label }}
                @if($route === 'admin.messages.index' && $unreadMessages)<span class="pill-count">{{ $unreadMessages }}</span>@endif
            </a>
        @endforeach
    </nav>
    <div class="sidebar-foot">
        <a href="{{ route('home') }}" target="_blank" rel="noopener">↗ View site</a>
        <a href="{{ route('admin.profile.edit') }}">👤 {{ auth()->user()->name }}</a>
        <form method="post" action="{{ route('admin.logout') }}">@csrf<button type="submit" class="linklike">⎋ Log out</button></form>
    </div>
</aside>

<div class="main">
    <header class="topbar">
        <button class="menu-btn" type="button" data-sidebar-toggle aria-label="Menu">☰</button>
        <h1>@yield('title', 'Dashboard')</h1>
        <div class="topbar-actions">@yield('actions')</div>
    </header>

    <div class="content">
        @if(session('success'))<div class="alert alert-success" role="status">{{ session('success') }}</div>@endif
        @if(session('error'))<div class="alert alert-error" role="alert">{{ session('error') }}</div>@endif
        @if($errors->any())
            <div class="alert alert-error" role="alert">
                <strong>Please fix the following:</strong>
                <ul>@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul>
            </div>
        @endif
        @yield('content')
    </div>
</div>
<script src="{{ asset('js/admin.js') }}?v={{ filemtime(public_path('js/admin.js')) }}" defer></script>
</body>
</html>
