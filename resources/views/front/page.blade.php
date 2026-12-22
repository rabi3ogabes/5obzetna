@extends('layouts.app')

@section('content')
@include('partials.breadcrumbs')
<article class="static-page">
    <header class="page-head">
        <h1>{{ $page->title }}</h1>
        <p class="muted">{{ __('Last updated') }}: <time datetime="{{ $page->updated_at->toDateString() }}">{{ $page->updated_at->translatedFormat('j F Y') }}</time></p>
    </header>
    <div class="prose">{!! $page->content !!}</div>
</article>
@endsection
