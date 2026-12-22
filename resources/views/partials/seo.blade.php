<title>{{ $seo->fullTitle() }}</title>
<meta name="description" content="{{ $seo->metaDescription() }}">
<meta name="robots" content="{{ $seo->robots }}">
<link rel="canonical" href="{{ $seo->canonicalUrl() }}">
@if($seo->prev)<link rel="prev" href="{{ $seo->prev }}">@endif
@if($seo->next)<link rel="next" href="{{ $seo->next }}">@endif
@if($settings['google_site_verification'])<meta name="google-site-verification" content="{{ $settings['google_site_verification'] }}">@endif
@if($settings['bing_site_verification'])<meta name="msvalidate.01" content="{{ $settings['bing_site_verification'] }}">@endif

<meta property="og:site_name" content="{{ $settings['site_name'] }}">
<meta property="og:locale" content="{{ app()->getLocale() === 'ar' ? 'ar_AR' : str_replace('-', '_', app()->getLocale()) }}">
<meta property="og:type" content="{{ $seo->type }}">
<meta property="og:title" content="{{ $seo->fullTitle() }}">
<meta property="og:description" content="{{ $seo->metaDescription() }}">
<meta property="og:url" content="{{ $seo->canonicalUrl() }}">
@if($seo->imageUrl())
<meta property="og:image" content="{{ $seo->imageUrl() }}">
<meta property="og:image:alt" content="{{ $seo->title ?: $settings['site_name'] }}">
@endif
<meta name="twitter:card" content="{{ $seo->imageUrl() ? 'summary_large_image' : 'summary' }}">
<meta name="twitter:title" content="{{ $seo->fullTitle() }}">
<meta name="twitter:description" content="{{ $seo->metaDescription() }}">
@if($seo->imageUrl())<meta name="twitter:image" content="{{ $seo->imageUrl() }}">@endif

@foreach($seo->allSchemas() as $schema)
<script type="application/ld+json" nonce="{{ $cspNonce }}">{!! json_encode($schema, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP) !!}</script>
@endforeach
